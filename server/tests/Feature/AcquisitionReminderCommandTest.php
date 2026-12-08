<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AcquisitionReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Turns SMS on and starts faking the HTTP gateway. Deliberately called
     * only right before the command under test runs — setup (placing and
     * delivering orders) happens with SMS left at its default disabled
     * state, so it never shows up in the Http::fake() recording and can't
     * pollute assertSent()/assertNothingSent() on the reminder itself.
     */
    private function enableSms(): void
    {
        config([
            'sms.enabled' => true,
            'sms.gateway_url' => 'https://gateway.example.test/SendSMS',
            'sms.api_key' => 'test-api-key',
            'sms.sender_id' => 'TESTIN',
            'sms.route' => '47',
            'sms.entity_id' => 'test-entity',
        ]);
        Http::fake(['gateway.example.test/*' => Http::response('000|Success', 200)]);
    }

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

    private function deliverFirstOrder(User $user, Product $product, User $admin): Order
    {
        $this->deliver($this->placeOrder($user, $product), $admin);

        return Order::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    /** Backdates a delivered order's updated_at without re-touching it on save. */
    private function backdate(Order $order, int $daysAgo): void
    {
        DB::table('orders')->where('id', $order->id)->update(['updated_at' => now()->subDays($daysAgo)]);
    }

    public function test_it_reminds_a_user_whose_first_delivered_order_landed_exactly_5_days_ago(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122233']);
        $product = Product::factory()->create();

        $order = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($order, 5);

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertSent(fn ($request) => $request['number'] === '919811122233'
            && str_contains($request['text'], 'surprise gift'));
    }

    public function test_it_reminds_a_user_whose_first_delivered_order_landed_exactly_10_days_ago(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122244']);
        $product = Product::factory()->create();

        $order = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($order, 10);

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertSent(fn ($request) => $request['number'] === '919811122244');
    }

    public function test_it_does_not_remind_outside_the_configured_day_offsets(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122255']);
        $product = Product::factory()->create();

        $order = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($order, 6); // not one of the default [5, 10] offsets

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_does_not_remind_a_user_who_already_placed_their_second_order(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122266']);
        $product = Product::factory()->create();

        $first = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($first, 5);
        $this->placeOrder($user, $product); // 2nd order already placed — milestone 2 reward row now exists

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_sends_the_order3_last_chance_reminder_off_the_second_delivery(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122277']);
        $product = Product::factory()->create();

        $this->deliverFirstOrder($user, $product, $admin);
        $second = $this->placeOrder($user, $product);
        $this->deliver($second, $admin);
        $this->backdate($second, 5);

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertSent(fn ($request) => $request['number'] === '919811122277'
            && str_contains($request['text'], 'Last chance'));
    }

    public function test_disabling_acquisition_sends_no_reminders(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122288']);
        $product = Product::factory()->create();

        $order = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($order, 5);
        StoreSetting::current()->update(['acquisition_enabled' => false]);

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_lowering_the_milestone_window_below_2_skips_the_order2_reminder(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['phone' => '9811122299']);
        $product = Product::factory()->create();

        $order = $this->deliverFirstOrder($user, $product, $admin);
        $this->backdate($order, 5);
        StoreSetting::current()->update(['acquisition_milestone_window' => 1]);

        $this->enableSms();
        $this->artisan('acquisition:send-reminders')->assertSuccessful();

        Http::assertNothingSent();
    }
}
