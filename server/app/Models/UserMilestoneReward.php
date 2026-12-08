<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Model;

class UserMilestoneReward extends Model
{
    use SerializesToCamelCase;

    protected $fillable = [
        'user_id',
        'milestone_order_number',
        'order_id',
        'acquisition_goodie_id',
        'coupon_id',
        'coupon_code',
        'revealed_at',
    ];

    protected function casts(): array
    {
        return [
            'milestone_order_number' => 'integer',
            'revealed_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function goodie()
    {
        return $this->belongsTo(AcquisitionGoodie::class, 'acquisition_goodie_id');
    }

    public function coupon()
    {
        return $this->belongsTo(Coupon::class);
    }
}
