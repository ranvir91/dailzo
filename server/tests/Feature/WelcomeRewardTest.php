<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomeRewardTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fresh_user_sees_the_active_welcome_coupon_as_pending(): void
    {
        Coupon::factory()->create(['code' => 'WELCOME', 'discount' => 50]);
        $user = User::factory()->create();

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon.code', 'WELCOME');
    }

    public function test_no_pending_reward_when_no_welcome_coupon_exists(): void
    {
        $user = User::factory()->create();

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon', null);
    }

    public function test_no_pending_reward_once_already_shown(): void
    {
        Coupon::factory()->create(['code' => 'WELCOME']);
        $user = User::factory()->create();
        $user->forceFill(['welcome_reward_shown_at' => now()])->save();

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon', null);
    }

    public function test_no_pending_reward_once_already_redeemed(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'WELCOME']);
        $user = User::factory()->create();
        CouponUsage::create(['coupon_id' => $coupon->id, 'user_id' => $user->id]);

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon', null);
    }

    public function test_no_pending_reward_when_first_order_only_and_user_already_has_orders(): void
    {
        Coupon::factory()->create(['code' => 'WELCOME', 'first_order_only' => true]);
        $user = User::factory()->create();
        Order::factory()->create(['user_id' => $user->id]);

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon', null);
    }

    public function test_revealing_marks_the_reward_shown_and_it_is_idempotent(): void
    {
        Coupon::factory()->create(['code' => 'WELCOME']);
        $user = User::factory()->create();

        $this->actingAsUser($user)->postJson('/api/v1/rewards/welcome/reveal')->assertOk();
        $user->refresh();
        $this->assertNotNull($user->welcome_reward_shown_at);

        $firstShownAt = $user->welcome_reward_shown_at;
        $this->actingAsUser($user)->postJson('/api/v1/rewards/welcome/reveal')->assertOk();
        $user->refresh();
        $this->assertTrue($firstShownAt->equalTo($user->welcome_reward_shown_at));

        $this->actingAsUser($user)->getJson('/api/v1/rewards/welcome')
            ->assertOk()
            ->assertJsonPath('data.coupon', null);
    }
}
