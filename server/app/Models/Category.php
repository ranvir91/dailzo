<?php

namespace App\Models;

use App\Support\CatalogCache;
use App\Support\ImageBackground;
use App\Support\SerializesToCamelCase;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory;
    use SerializesToCamelCase;
    use SoftDeletes;

    protected static function booted(): void
    {
        // Keeps the cached /categories list AND /products list (categories
        // eager-load into it) from serving stale data past this save/delete.
        static::saved(fn () => CatalogCache::forgetAll());
        static::deleted(fn () => CatalogCache::forgetAll());

        // The upload form resizes client-side with "contain" (see
        // CategoryResource) so nothing gets cropped, but that leaves
        // transparent padding wherever the icon doesn't fill the full
        // 120x120 square — flatten it onto white so it doesn't look
        // see-through against the app's own background.
        static::saving(function (Category $category) {
            if ($category->isDirty('icon_url') && filled($category->icon_url)) {
                ImageBackground::flattenToWhite('web', $category->icon_url);
            }
        });
    }

    protected $fillable = [
        'name',
        'slug',
        'description',
        'icon_url',
        'tax_rate',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'tax_rate' => 'decimal:2',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
