<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\User;

/**
 * The one-time "welcome coupon" reveal for a new customer — distinct from
 * AcquisitionService's order-milestone mechanic: this is a single,
 * admin-created shared coupon (code WELCOME, per_user_limit 1), not an
 * auto-issued per-user one, and the trigger is login rather than an order
 * event. welcome_reward_shown_at on the user is the idempotency guard,
 * parallel to UserMilestoneReward.revealed_at.
 */
class WelcomeRewardService
{
    public function pendingFor(User $user): ?Coupon
    {
        if ($user->welcome_reward_shown_at !== null) {
            return null;
        }

        $coupon = Coupon::where('code', 'WELCOME')->active()->first();
        if (! $coupon) {
            return null;
        }

        $alreadyUsed = CouponUsage::where('coupon_id', $coupon->id)
            ->where('user_id', $user->id)
            ->exists();
        if ($alreadyUsed) {
            return null;
        }

        if ($coupon->first_order_only && $user->orders()->exists()) {
            return null;
        }

        return $coupon;
    }

    public function markShown(User $user): void
    {
        if ($user->welcome_reward_shown_at === null) {
            $user->welcome_reward_shown_at = now();
            $user->save();
        }
    }
}
