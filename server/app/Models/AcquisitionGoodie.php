<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AcquisitionGoodie extends Model
{
    use HasFactory;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected $fillable = [
        'milestone_order_number',
        'name',
        'description',
        'image',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'milestone_order_number' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeForMilestone($query, int $milestoneOrderNumber)
    {
        return $query->where('milestone_order_number', $milestoneOrderNumber);
    }
}
