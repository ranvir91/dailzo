<?php

namespace App\Services;

use App\Models\Coupon;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Coupon validation + payload mapping, ported from the NestJS CouponsService.
 *
 * Date handling: the store runs in India, so a bare "YYYY-MM-DD" from the admin's
 * date picker means midnight IST (start) or end-of-day IST (expiry), not UTC.
 * Full datetime strings pass through untouched.
 */
class CouponService
{
    public const TYPES = ['FIXED', 'PERCENTAGE'];

    private const DATE_ONLY = '/^\d{4}-\d{2}-\d{2}$/';

    public function parseDate(string $value, bool $endOfDay): CarbonImmutable
    {
        if (! preg_match(self::DATE_ONLY, $value)) {
            return CarbonImmutable::parse($value);
        }

        $time = $endOfDay ? '23:59:59.999' : '00:00:00';

        return CarbonImmutable::parse("{$value} {$time}", 'Asia/Kolkata')->utc();
    }

    /** Aborts with a 400 + the specific message, matching the old BadRequestException. */
    public function validate(array $input, bool $creating): void
    {
        $fail = fn (string $message) => abort(400, $message);

        if ($creating && empty(trim($input['code'] ?? ''))) {
            $fail('Coupon code is required');
        }

        if (($creating || array_key_exists('type', $input)) && ! in_array($input['type'] ?? null, self::TYPES, true)) {
            $fail('Coupon type must be FIXED or PERCENTAGE');
        }

        if ($creating) {
            $discount = $input['discount'] ?? null;
            if ($discount === null || $discount === '' || ! is_numeric($discount) || (float) $discount <= 0) {
                $fail('Enter a valid discount value');
            }
        }

        if (array_key_exists('discount', $input) && ($input['type'] ?? null) === 'PERCENTAGE' && (float) $input['discount'] > 100) {
            $fail('Percentage discount cannot exceed 100');
        }

        if (! empty($input['startsAt']) && ! empty($input['expiresAt'])
            && $this->parseDate($input['startsAt'], false)->gt($this->parseDate($input['expiresAt'], true))) {
            $fail('Validity start date must be before the end date');
        }
    }

    /** Maps request keys to model columns, applying the same coercions as before. */
    public function toColumns(array $input, bool $creating): array
    {
        $data = [];
        $has = fn (string $k) => array_key_exists($k, $input);
        $blank = fn ($v) => $v === '' || $v === null;

        if ($has('code')) {
            $data['code'] = strtoupper(trim($input['code']));
        }
        if ($has('description')) {
            $data['description'] = $input['description'] ?: null;
        }
        if ($has('type')) {
            $data['type'] = $input['type'];
        }
        if ($has('discount')) {
            $data['discount'] = (float) $input['discount'];
        }
        if ($has('maxDiscountAmount')) {
            $data['max_discount_amount'] = $blank($input['maxDiscountAmount']) ? null : (float) $input['maxDiscountAmount'];
        }
        if ($has('minOrderValue')) {
            $data['min_order_value'] = $blank($input['minOrderValue']) ? 0 : (float) $input['minOrderValue'];
        }
        if ($has('startsAt')) {
            $data['starts_at'] = $input['startsAt'] ? $this->parseDate($input['startsAt'], false) : null;
        }
        if ($has('expiresAt')) {
            $data['expires_at'] = $input['expiresAt'] ? $this->parseDate($input['expiresAt'], true) : null;
        }
        if ($has('usageLimit')) {
            $data['usage_limit'] = $blank($input['usageLimit']) ? null : (int) $input['usageLimit'];
        }
        if ($has('perUserLimit')) {
            $data['per_user_limit'] = $blank($input['perUserLimit']) ? null : (int) $input['perUserLimit'];
        }
        if ($has('firstOrderOnly')) {
            $data['first_order_only'] = (bool) $input['firstOrderOnly'];
        }
        if ($has('isActive')) {
            $data['is_active'] = (bool) $input['isActive'];
        }

        if ($creating) {
            $data['is_active'] ??= true;
            $data['per_user_limit'] ??= 1;
            $data['min_order_value'] ??= 0;
        }

        return $data;
    }

    /**
     * Validates a coupon code against every rule it carries (active/date
     * window, min order value, first-order-only, usage_limit, per_user_limit)
     * and computes the discount for the given subtotal. Call this inside the
     * same DB transaction that creates the order — it locks the coupon row so
     * two concurrent checkouts by the same user can't both slip past
     * per_user_limit.
     *
     * @return array{coupon: ?Coupon, discount: float}
     */
    public function resolveForCheckout(?string $code, User $user, float $subtotal): array
    {
        $code = trim((string) $code);
        if ($code === '') {
            return ['coupon' => null, 'discount' => 0.0];
        }

        $fail = fn (string $message) => abort(400, $message);

        $coupon = Coupon::active()->where('code', strtoupper($code))->lockForUpdate()->first();
        if (! $coupon) {
            $fail('This coupon is invalid or no longer active');
        }

        if ($subtotal < (float) $coupon->min_order_value) {
            $fail("Minimum order value for this coupon is ₹{$coupon->min_order_value}");
        }

        if ($coupon->first_order_only && $user->orders()->exists()) {
            $fail('This coupon is valid only on your first order');
        }

        if ($coupon->usage_limit !== null && $coupon->usages()->count() >= $coupon->usage_limit) {
            $fail('This coupon has reached its usage limit');
        }

        if ($coupon->per_user_limit !== null
            && $coupon->usages()->where('user_id', $user->id)->count() >= $coupon->per_user_limit) {
            $fail('You have already used this coupon the maximum number of times');
        }

        // Set only for coupons auto-issued to one specific user (e.g. the
        // acquisition-milestone cashback reward) — closes off the code
        // being redeemed by anyone else who happens to see it.
        if ($coupon->issued_to_user_id && $coupon->issued_to_user_id !== $user->id) {
            $fail('This coupon was issued to a different account');
        }

        $discount = $coupon->type === 'PERCENTAGE'
            ? $subtotal * ((float) $coupon->discount / 100)
            : (float) $coupon->discount;

        if ($coupon->type === 'PERCENTAGE' && $coupon->max_discount_amount !== null) {
            $discount = min($discount, (float) $coupon->max_discount_amount);
        }

        return ['coupon' => $coupon, 'discount' => round(min($discount, $subtotal), 2)];
    }
}
