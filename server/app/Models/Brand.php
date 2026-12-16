<?php

namespace App\Models;

use App\Support\CatalogCache;
use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Brand extends Model
{
    use HasFactory;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected static function booted(): void
    {
        // Brands eager-load into the cached /products list (see
        // ProductController::index), so a rename must invalidate it too.
        static::saved(fn () => CatalogCache::forgetProducts());
        static::deleted(fn () => CatalogCache::forgetProducts());
    }

    protected $fillable = [
        'name',
        'slug',
        'is_active',
    ];

    protected $hidden = ['created_at', 'updated_at', 'deleted_at'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
