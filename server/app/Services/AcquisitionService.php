<?php

namespace App\Services;

use App\Models\AcquisitionGoodie;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\StoreSetting;
use App\Models\User;
use App\Models\UserMilestoneReward;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;

/**
 * The "customer acquisition & retention" milestone mechanic: a goodie
 * (picked from the admin-configured catalog — see AcquisitionGoodieResource)
 * for a customer's 1st and 2nd order, and an auto-issued cashback coupon for
 * their 3rd — dormant again once StoreSetting::acquisition_milestone_window
 * orders have passed.
 *
 * Two distinct trigger points, not one: a goodie for milestones 1/2 is a
 * *physical* item a human packer bundles into the shipment, so it must be
 * decided and visible in Octa before the order ships — hence
 * assignGoodieForPacking() runs at order placement. The milestone-3 coupon,
 * by contrast, should only be issued after a *confirmed* delivery (no
 * cashback for an order that's later cancelled) — hence onOrderDelivered().
 */
class AcquisitionService
{
    public function __construct(private readonly SmsService $sms) {}

    /** Call once, right after an order's creating transaction has committed (OrderController::store). */
    public function assignGoodieForPacking(Order $order): void
    {
        $settings = StoreSetting::current();
        if (! $settings->acquisition_enabled) {
            return;
        }

        $user = $order->user;
        $milestoneNumber = $user->orders()->count(); // this order included

        if (! in_array($milestoneNumber, [1, 2], true) || $milestoneNumber > (int) $settings->acquisition_milestone_window) {
            return;
        }

        if ($milestoneNumber === 1 && (float) $order->total < (float) $settings->acquisition_order1_min_value) {
            return;
        }

        if ($this->alreadyGranted($user->id, $milestoneNumber)) {
            return;
        }

        $candidates = AcquisitionGoodie::active()->forMilestone($milestoneNumber)->get();
        // Uniform random among whichever are active for this slot — simplest
        // fair mechanism; an admin flips is_active off for a goodie that's
        // run out rather than this tracking any stock count. If none are
        // active, still record the milestone (acquisition_goodie_id null)
        // rather than silently losing it — a marketing misconfiguration
        // must never block an order.
        $goodie = $candidates->isNotEmpty() ? $candidates->random() : null;

        $this->createRewardRow([
            'user_id' => $user->id,
            'milestone_order_number' => $milestoneNumber,
            'order_id' => $order->id,
            'acquisition_goodie_id' => $goodie?->id,
        ]);
    }

    /** Call whenever an order is confirmed DELIVERED (both the admin and real delivery-partner call sites). */
    public function onOrderDelivered(Order $order): void
    {
        $settings = StoreSetting::current();
        if (! $settings->acquisition_enabled) {
            return;
        }

        $user = $order->user;
        $milestoneNumber = $user->orders()->where('status', 'DELIVERED')->count();

        if ($milestoneNumber > (int) $settings->acquisition_milestone_window) {
            return;
        }

        if (in_array($milestoneNumber, [1, 2], true)) {
            $this->notifyGoodieReady($user, $milestoneNumber);

            return;
        }

        if ($milestoneNumber === 3) {
            $this->grantCouponMilestone($user, $order, $settings);
        }
    }

    /**
     * Derives the customer-facing acquisition state entirely from existing
     * rows — no denormalized "status" column to keep in sync. Milestone 3 is
     * the hardcoded final reward (the coupon), same as onOrderDelivered()
     * above, regardless of how high acquisition_milestone_window is set.
     */
    public function statusFor(User $user): array
    {
        $settings = StoreSetting::current();
        $deliveredOrders = $user->orders()->where('status', 'DELIVERED')->orderBy('updated_at')->get();
        $completedOrders = $deliveredOrders->count();

        $effectiveWindow = min(3, (int) $settings->acquisition_milestone_window);
        $currentMilestone = $settings->acquisition_enabled && $completedOrders < $effectiveWindow
            ? $completedOrders + 1
            : null;

        $nextMilestoneDeadline = null;
        if ($currentMilestone === 2) {
            $nextMilestoneDeadline = $deliveredOrders->get(0)?->updated_at
                ?->copy()->addDays((int) $settings->acquisition_order2_deadline_days);
        } elseif ($currentMilestone === 3) {
            $nextMilestoneDeadline = $deliveredOrders->get(1)?->updated_at
                ?->copy()->addDays((int) $settings->acquisition_order3_deadline_days);
        }

        $daysRemaining = null;
        if ($nextMilestoneDeadline) {
            $daysRemaining = $nextMilestoneDeadline->isFuture()
                ? (int) ceil(now()->diffInHours($nextMilestoneDeadline) / 24)
                : 0;
        }

        $reward = UserMilestoneReward::where('user_id', $user->id)
            ->whereNull('revealed_at')
            ->orderBy('milestone_order_number')
            ->with(['goodie', 'coupon'])
            ->first();

        return [
            'inAcquisitionWindow' => $currentMilestone !== null,
            'completedOrders' => $completedOrders,
            'currentMilestone' => $currentMilestone,
            'nextMilestoneDeadline' => $nextMilestoneDeadline?->toIso8601String(),
            'daysRemaining' => $daysRemaining,
            'unrevealedReward' => $reward ? $this->presentReward($reward) : null,
            'bannerMessage' => $currentMilestone === 3
                ? "You're 1 step away from your final reward!"
                : null,
        ];
    }

    private function presentReward(UserMilestoneReward $reward): array
    {
        return [
            'id' => $reward->id,
            'milestoneOrderNumber' => $reward->milestone_order_number,
            'type' => $reward->coupon_id ? 'coupon' : 'goodie',
            'goodieName' => $reward->goodie?->name,
            'goodieImage' => $reward->goodie?->image,
            'couponCode' => $reward->coupon_code,
            'couponAmount' => $reward->coupon?->discount,
        ];
    }

    private function notifyGoodieReady(User $user, int $milestoneNumber): void
    {
        // Only notify if a reward row actually exists for this milestone —
        // e.g. acquisition was disabled at placement time, so there's
        // nothing to tell them about.
        $exists = UserMilestoneReward::where('user_id', $user->id)
            ->where('milestone_order_number', $milestoneNumber)
            ->exists();

        if ($exists && $user->phone) {
            $this->sms->send($user->phone, 'acquisition_milestone_unlocked', ['milestone' => $milestoneNumber]);
        }
    }

    private function grantCouponMilestone(User $user, Order $order, StoreSetting $settings): void
    {
        if ($this->alreadyGranted($user->id, 3)) {
            return;
        }

        $coupon = Coupon::create([
            'code' => $this->generateUniqueCouponCode(),
            'issued_to_user_id' => $user->id,
            'description' => 'Thank-you reward for completing your 3rd order',
            'type' => 'FIXED',
            'discount' => $settings->acquisition_coupon_amount,
            'min_order_value' => 0,
            'expires_at' => now()->addDays(30),
            'usage_limit' => 1,
            'per_user_limit' => 1,
            'first_order_only' => false,
            'is_active' => true,
        ]);

        $granted = $this->createRewardRow([
            'user_id' => $user->id,
            'milestone_order_number' => 3,
            'order_id' => $order->id,
            'coupon_id' => $coupon->id,
            'coupon_code' => $coupon->code,
        ]);

        if (! $granted) {
            // Lost a race to a concurrent "mark delivered" call — the other
            // call's coupon is the one of record, so this one would
            // otherwise be an orphaned, never-referenced duplicate.
            $coupon->delete();

            return;
        }

        if ($user->phone) {
            $this->sms->send($user->phone, 'acquisition_coupon_issued', [
                'code' => $coupon->code,
                'amount' => number_format((float) $coupon->discount, 2),
            ]);
        }
    }

    private function alreadyGranted(int $userId, int $milestoneNumber): bool
    {
        return UserMilestoneReward::where('user_id', $userId)
            ->where('milestone_order_number', $milestoneNumber)
            ->exists();
    }

    /**
     * Returns false (instead of throwing) if a concurrent call already won
     * the race — the unique (user_id, milestone_order_number) index is the
     * real idempotency guard, this is just surfacing its outcome.
     */
    private function createRewardRow(array $attributes): bool
    {
        try {
            UserMilestoneReward::create($attributes);

            return true;
        } catch (QueryException $e) {
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            return false;
        }
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        return (int) ($e->errorInfo[1] ?? 0) === 1062; // MySQL duplicate-entry error code
    }

    private function generateUniqueCouponCode(): string
    {
        do {
            $code = 'ACQ'.strtoupper(Str::random(8));
        } while (Coupon::where('code', $code)->exists());

        return $code;
    }
}
