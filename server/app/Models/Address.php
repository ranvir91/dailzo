<?php

namespace App\Models;

use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Address extends Model
{
    use HasFactory;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'label',
        'line1',
        'line2',
        'city',
        'state',
        'pincode',
        'latitude',
        'longitude',
        'maps_link',
        'is_default',
    ];

    /** Not read by the app and no Filament resource edits Address, so hiding these is safe everywhere. */
    protected $hidden = ['created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'latitude' => 'float',
            'longitude' => 'float',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
