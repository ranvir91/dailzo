<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Offer extends Model
{
    use HasFactory;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'tag',
        'image',
        'starts_at',
        'expires_at',
        'is_active',
        'sort_order',
    ];

    /**
     * Not read by the app. OfferResource's form never binds to these
     * (only a Table column reads created_at, via direct property access,
     * not toArray()), so hiding them doesn't affect Atlas.
     */
    protected $hidden = ['created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** Same shape as Coupon::scopeActive() — active, in-window offers for the storefront. */
    public function scopeActive($query)
    {
        $now = now();

        return $query->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', $now));
    }
}
