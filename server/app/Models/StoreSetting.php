<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    use SerializesToCamelCase;

    /** Defaults used when the settings row does not exist yet. */
    public const DEFAULTS = [
        'delivery_charges' => 29,
        'tax' => 5,
        'min_order_value' => 0,
        'min_order_value_enabled' => false,
        'max_freebie_quantity_per_order' => 1,
        'maintenance_mode' => false,
        'app_version' => '1.0.0',
        'store_open_time' => '09:00',
        'store_close_time' => '21:00',
        'payment_methods' => ['COD', 'UPI', 'Cards'],
        // See AcquisitionService: milestone 1/2 are goodies, milestone 3 is
        // an auto-issued coupon for this amount.
        'acquisition_milestone_window' => 3,
        'acquisition_order1_min_value' => 0,
        'acquisition_order2_deadline_days' => 14,
        'acquisition_order3_deadline_days' => 30,
        'acquisition_reminder_days' => [5, 10],
        'acquisition_coupon_amount' => 150,
        'acquisition_enabled' => true,
        'live_tracking_enabled' => false,
        // Some products carry 6+ images — capped here so the catalog API
        // response (one entry per product, every time it's fetched) stays
        // light. Atlas itself is unaffected; this only trims what
        // ProductController::presentProduct() sends to the app.
        'max_product_images' => 4,
        'notice_enabled' => false,
        'notice_message' => null,
    ];

    protected $fillable = [
        'delivery_charges',
        'tax',
        'min_order_value',
        'min_order_value_enabled',
        'max_freebie_quantity_per_order',
        'maintenance_mode',
        'app_version',
        'store_open_time',
        'store_close_time',
        'payment_methods',
        'acquisition_milestone_window',
        'acquisition_order1_min_value',
        'acquisition_order2_deadline_days',
        'acquisition_order3_deadline_days',
        'acquisition_reminder_days',
        'acquisition_coupon_amount',
        'acquisition_enabled',
        'live_tracking_enabled',
        'max_product_images',
        'payment_qr_code',
        'invoice_signature',
        'business_name',
        'business_address',
        'business_state',
        'business_pincode',
        'gstin',
        'pan',
        'fssai_license',
        'cin',
        'notice_enabled',
        'notice_message',
    ];

    /**
     * Not read by the app. ManageStoreSettings fills its form from an
     * explicit field list (not $record->attributesToArray()), so hiding
     * these doesn't affect Atlas.
     */
    protected $hidden = ['created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'delivery_charges' => 'decimal:2',
            'tax' => 'decimal:2',
            'min_order_value' => 'decimal:2',
            'min_order_value_enabled' => 'boolean',
            'max_freebie_quantity_per_order' => 'integer',
            'maintenance_mode' => 'boolean',
            'payment_methods' => 'array',
            'acquisition_milestone_window' => 'integer',
            'acquisition_order1_min_value' => 'decimal:2',
            'acquisition_order2_deadline_days' => 'integer',
            'acquisition_order3_deadline_days' => 'integer',
            'acquisition_reminder_days' => 'array',
            'acquisition_coupon_amount' => 'decimal:2',
            'acquisition_enabled' => 'boolean',
            'live_tracking_enabled' => 'boolean',
            'max_product_images' => 'integer',
            'notice_enabled' => 'boolean',
        ];
    }

    /** Returns the single settings row, creating it from DEFAULTS on first access. */
    public static function current(): self
    {
        return static::query()->firstOr(fn () => static::query()->create(self::DEFAULTS));
    }
}
