<?php

namespace Tests\Feature;

use App\Models\AcquisitionGoodie;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\UserMilestoneReward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AcquisitionStatusApiTest extends TestCase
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
        $order->update(['status' => 'OUT_FOR_DELIVERY']);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/orders/{$order->id}/status", ['status' => 'DELIVERED'])
            ->assertOk();
    }

    public function test_status_for_a_brand_new_user_shows_milestone_1_and_no_deadline(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsUser($user)->getJson('/api/v1/acquisition/status')->assertOk();

        $response->assertJsonPath('data.inAcquisitionWindow', true);
        $response->assertJsonPath('data.completedOrders', 0);
        $response->assertJsonPath('data.currentMilestone', 1);
        $response->assertJsonPath('data.nextMilestoneDeadline', null);
        $response->assertJsonPath('data.unrevealedReward', null);
        $response->assertJsonPath('data.bannerMessage', null);
    }

    public function test_status_after_the_first_delivery_shows_milestone_2_with_a_deadline_and_an_unrevealed_goodie(): void
    {
        $goodie = AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $product = Product::factory()->create();

        $this->deliver($this->placeOrder($user, $product), $admin);

        $response = $this->actingAsUser($user)->getJson('/api/v1/acquisition/status')->assertOk();

        $response->assertJsonPath('data.completedOrders', 1);
        $response->assertJsonPath('data.currentMilestone', 2);
        $response->assertJsonPath('data.unrevealedReward.type', 'goodie');
        $response->assertJsonPath('data.unrevealedReward.goodieName', $goodie->name);
        $this->assertNotNull($response->json('data.nextMilestoneDeadline'));
        $this->assertSame(14, $response->json('data.daysRemaining'));
    }

    public function test_status_after_the_third_delivery_shows_the_final_banner_and_an_unrevealed_coupon(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $product = Product::factory()->create();

        for ($i = 0; $i < 2; $i++) {
            $order = $this->placeOrder($user, $product);
            $this->deliver($order, $admin);
            // Reveal each goodie as it's earned — statusFor() surfaces the
            // oldest *unrevealed* reward, so leaving earlier ones unrevealed
            // would hide the milestone-3 coupon behind them.
            $reward = UserMilestoneReward::where('order_id', $order->id)->first();
            $this->actingAsUser($user)->postJson("/api/v1/acquisition/rewards/{$reward->id}/reveal")->assertOk();
        }

        $statusAfterSecond = $this->actingAsUser($user)->getJson('/api/v1/acquisition/status')->assertOk();
        $statusAfterSecond->assertJsonPath('data.currentMilestone', 3);
        $statusAfterSecond->assertJsonPath('data.bannerMessage', "You're 1 step away from your final reward!");

        $this->deliver($this->placeOrder($user, $product), $admin);

        $response = $this->actingAsUser($user)->getJson('/api/v1/acquisition/status')->assertOk();
        $response->assertJsonPath('data.completedOrders', 3);
        $response->assertJsonPath('data.inAcquisitionWindow', false);
        $response->assertJsonPath('data.unrevealedReward.type', 'coupon');
        $this->assertNotNull($response->json('data.unrevealedReward.couponCode'));
    }

    public function test_revealing_a_reward_sets_revealed_at_and_is_idempotent(): void
    {
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $this->placeOrder($user, $product);

        $reward = UserMilestoneReward::where('user_id', $user->id)->firstOrFail();

        $first = $this->actingAsUser($user)
            ->postJson("/api/v1/acquisition/rewards/{$reward->id}/reveal")
            ->assertOk();
        $revealedAt = $first->json('data.revealedAt');
        $this->assertNotNull($revealedAt);

        $second = $this->actingAsUser($user)
            ->postJson("/api/v1/acquisition/rewards/{$reward->id}/reveal")
            ->assertOk();
        $this->assertSame($revealedAt, $second->json('data.revealedAt'));
    }

    public function test_revealing_another_users_reward_404s(): void
    {
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1]);
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $product = Product::factory()->create();
        $this->placeOrder($owner, $product);

        $reward = UserMilestoneReward::where('user_id', $owner->id)->firstOrFail();

        $this->actingAsUser($intruder)
            ->postJson("/api/v1/acquisition/rewards/{$reward->id}/reveal")
            ->assertStatus(404);
    }
}
