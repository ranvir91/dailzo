<?php

namespace Tests\Feature;

use App\Models\AcquisitionGoodie;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use App\Models\UserMilestoneReward;
use App\Services\AcquisitionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcquisitionMilestoneTest extends TestCase
{
    use RefreshDatabase;

    private function placeOrder(User $user, Product $product): Order
    {
        $this->actingAsUser($user)->postJson('/api/v1/orders', [
            'paymentMethod' => 'COD',
            'total' => 1,
            'items' => [['productId' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        return Order::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function deliver(Order $order, User $admin): void
    {
        // Bypass the full status-transition chain (not what's under test
        // here) by starting the order where OUT_FOR_DELIVERY -> DELIVERED
        // is a valid transition, same shortcut OrderApiTest itself uses.
        $order->update(['status' => 'OUT_FOR_DELIVERY']);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'DELIVERED'])
            ->assertOk();
    }

    public function test_placing_a_first_order_assigns_the_active_milestone_1_goodie(): void
    {
        $goodie = AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $order = $this->placeOrder($user, $product);

        $this->assertDatabaseHas('user_milestone_rewards', [
            'user_id' => $user->id,
            'milestone_order_number' => 1,
            'order_id' => $order->id,
            'acquisition_goodie_id' => $goodie->id,
        ]);
    }

    public function test_placing_a_second_order_assigns_the_milestone_2_goodie(): void
    {
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $goodie2 = AcquisitionGoodie::factory()->create(['milestone_order_number' => 2]);
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $this->placeOrder($user, $product);
        $second = $this->placeOrder($user, $product);

        $this->assertDatabaseHas('user_milestone_rewards', [
            'user_id' => $user->id,
            'milestone_order_number' => 2,
            'order_id' => $second->id,
            'acquisition_goodie_id' => $goodie2->id,
        ]);
    }

    public function test_lowering_the_milestone_window_stops_further_goodie_assignment(): void
    {
        StoreSetting::current()->update(['acquisition_milestone_window' => 1]);
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 2]);
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $this->placeOrder($user, $product);
        $second = $this->placeOrder($user, $product);

        $this->assertDatabaseMissing('user_milestone_rewards', [
            'user_id' => $user->id,
            'order_id' => $second->id,
        ]);
    }

    public function test_disabling_acquisition_grants_nothing(): void
    {
        StoreSetting::current()->update(['acquisition_enabled' => false]);
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $this->placeOrder($user, $product);

        $this->assertSame(0, UserMilestoneReward::where('user_id', $user->id)->count());
    }

    public function test_first_order_below_the_configured_min_value_grants_no_goodie(): void
    {
        StoreSetting::current()->update(['acquisition_order1_min_value' => 200, 'delivery_charges' => 0]);
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 100, 'discounted_price' => null]);

        $order = $this->placeOrder($user, $product);

        $this->assertDatabaseMissing('user_milestone_rewards', [
            'user_id' => $user->id,
            'order_id' => $order->id,
        ]);
    }

    public function test_first_order_at_or_above_the_configured_min_value_still_grants_the_goodie(): void
    {
        StoreSetting::current()->update(['acquisition_order1_min_value' => 200, 'delivery_charges' => 0]);
        $goodie = AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create(['price' => 200, 'discounted_price' => null]);

        $order = $this->placeOrder($user, $product);

        $this->assertDatabaseHas('user_milestone_rewards', [
            'user_id' => $user->id,
            'milestone_order_number' => 1,
            'order_id' => $order->id,
            'acquisition_goodie_id' => $goodie->id,
        ]);
    }

    public function test_delivering_the_third_order_issues_a_one_time_coupon_scoped_to_that_user(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9800000001']);
        $product = Product::factory()->create();

        $orders = [];
        for ($i = 0; $i < 3; $i++) {
            $orders[] = $this->placeOrder($user, $product);
        }
        foreach ($orders as $order) {
            $this->deliver($order, $admin);
        }

        $reward = UserMilestoneReward::where('user_id', $user->id)->where('milestone_order_number', 3)->first();
        $this->assertNotNull($reward);
        $this->assertNotNull($reward->coupon_id);

        $coupon = Coupon::findOrFail($reward->coupon_id);
        $this->assertSame($user->id, $coupon->issued_to_user_id);
        $this->assertSame(1, $coupon->usage_limit);
        $this->assertSame(1, $coupon->per_user_limit);
        $this->assertSame('150.00', (string) $coupon->discount);
        $this->assertSame($coupon->code, $reward->coupon_code);
    }

    public function test_a_cancelled_order_never_triggers_the_coupon_milestone(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $product = Product::factory()->create();

        for ($i = 0; $i < 2; $i++) {
            $this->deliver($this->placeOrder($user, $product), $admin);
        }
        $third = $this->placeOrder($user, $product);

        $third->update(['status' => 'PROCESSING']);
        $this->actingAsUser($admin)
            ->patchJson("/api/v1/orders/{$third->id}/status", ['status' => 'CANCELLED'])
            ->assertOk();

        $this->assertSame(0, UserMilestoneReward::where('user_id', $user->id)->where('milestone_order_number', 3)->count());
    }

    public function test_the_auto_issued_coupon_can_only_be_redeemed_by_its_own_user(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $product = Product::factory()->create(['discounted_price' => 500, 'price' => 500]);

        for ($i = 0; $i < 3; $i++) {
            $this->deliver($this->placeOrder($owner, $product), $admin);
        }

        $reward = UserMilestoneReward::where('user_id', $owner->id)->where('milestone_order_number', 3)->firstOrFail();
        $code = $reward->coupon_code;

        $this->actingAsUser($otherUser)->postJson('/api/v1/orders', [
            'paymentMethod' => 'COD',
            'total' => 1,
            'couponCode' => $code,
            'items' => [['productId' => $product->id, 'quantity' => 1]],
        ])->assertStatus(400);

        $response = $this->actingAsUser($owner)->postJson('/api/v1/orders', [
            'paymentMethod' => 'COD',
            'total' => 1,
            'couponCode' => $code,
            'items' => [['productId' => $product->id, 'quantity' => 1]],
        ])->assertOk();

        // couponId isn't in the API response (the app never reads it there)
        // — so this checks the snapshot directly on the model instead.
        $order = Order::findOrFail($response->json('data.id'));
        $this->assertSame(Coupon::where('code', $code)->value('id'), $order->coupon_id);
    }

    public function test_granting_the_coupon_milestone_twice_for_the_same_order_only_issues_one_coupon(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $orders = [];
        for ($i = 0; $i < 3; $i++) {
            $orders[] = $this->placeOrder($user, $product);
        }
        foreach ($orders as $order) {
            $order->update(['status' => 'DELIVERED']);
        }

        $service = app(AcquisitionService::class);
        $service->onOrderDelivered($orders[2]);
        $service->onOrderDelivered($orders[2]);

        $this->assertSame(1, UserMilestoneReward::where('user_id', $user->id)->where('milestone_order_number', 3)->count());
        $this->assertSame(1, Coupon::where('issued_to_user_id', $user->id)->count());
    }
}
