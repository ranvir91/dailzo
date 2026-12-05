<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Cache keys for the public /products and /categories list endpoints
 * (ProductController::index / CategoryController::index). Kept here rather
 * than as constants on the controllers so the Product/Category/Brand model
 * events that invalidate them don't need a models -> controllers dependency.
 */
class CatalogCache
{
    public const PRODUCTS = 'api.products.index';

    public const CATEGORIES = 'api.categories.index';

    public static function forgetProducts(): void
    {
        Cache::forget(self::PRODUCTS);
    }

    public static function forgetCategories(): void
    {
        Cache::forget(self::CATEGORIES);
    }

    // Categories eager-load into the products listing, so a category edit
    // invalidates both.
    public static function forgetAll(): void
    {
        self::forgetProducts();
        self::forgetCategories();
    }
}
