<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use App\Support\UploadPath;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    private const PER_PAGE = 20;

    /** Memoized per request — see maxProductImages(). */
    private ?int $maxProductImages = null;

    private const DISCOUNT_SQL = 'CASE WHEN discounted_price IS NOT NULL AND discounted_price > 0 '
        . 'AND discounted_price < price THEN ((price - discounted_price) / price) ELSE 0 END';

    public function index(Request $request): JsonResponse
    {
        $page = max(1, (int) $request->integer('page', 1));
        $categoryId = trim((string) $request->query('category', ''));
        $search = trim((string) $request->query('search', ''));
        $tag = trim((string) $request->query('tag', ''));
        $excludeId = trim((string) $request->query('exclude', ''));
        $sort = trim((string) $request->query('sort', 'recommended'));
        // Bypasses pagination entirely — used only by the app's freebie-unlock
        // check (see _checkFreebieUnlocks in main.dart), which needs every
        // freebie-flagged product regardless of which catalog page is loaded.
        // Freebie products are a handful of curated promo items, never
        // anywhere near page-size, so an unpaginated query here is safe.
        $onlyFreebies = $request->boolean('onlyFreebies');

        // The home screen's very first paint (before any category/search/sort
        // filter has been touched) is the one request shape that still needs
        // to be instant and offline-tolerant — see ApiService._fetchCachedBody
        // on the client. Every other combination (a category tap, typing in
        // search, picking a sort, "similar products", tag-filtered offers)
        // bypasses the cache and hits the DB directly, same as Orders'
        // forPage() pagination below: no COUNT query, the client just infers
        // "more pages" from getting a full page back.
        $isDefaultQuery = $page === 1 && $categoryId === '' && $search === ''
            && $tag === '' && $excludeId === '' && $sort === 'recommended' && ! $onlyFreebies;

        $fetch = function () use ($page, $categoryId, $search, $tag, $excludeId, $sort, $onlyFreebies) {
            // Variant children (parent_id set — e.g. "Aata 10kg" under "Aata
            // 5kg") are full catalog entries in their own right, same as any
            // other product — browse and search both need to find them
            // individually (a customer searching "Savlon 500ml" expects that
            // exact size to show up, not just the family head). parent_id is
            // only used to group siblings on a product's own detail page
            // (see show() below), never to hide them from the listing.
            $query = Product::active()->with(['category', 'brand'])->withCount('variants');

            if ($categoryId !== '') {
                $query->where('category_id', $categoryId);
            }
            if ($excludeId !== '') {
                $query->where('id', '!=', $excludeId);
            }
            if ($search !== '') {
                $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%"));
            }
            if ($tag !== '') {
                // tags is a JSON array of plain strings (see Product::casts) —
                // a lowercased LIKE on the raw JSON mirrors Product::hasTag's
                // case-insensitive membership check closely enough for this.
                $query->whereRaw('LOWER(tags) LIKE ?', ['%"' . strtolower($tag) . '"%']);
            }
            if ($onlyFreebies) {
                $query->where('is_freebie', true);
            }

            $this->applySort($query, $sort);

            return $onlyFreebies ? $query->get() : $query->forPage($page, self::PER_PAGE)->get();
        };

        // Cached (invalidated from Product/Category/Brand model events, see
        // CatalogCache) so a basic shared-hosting DB connection pool isn't
        // hit on every app open — the 10-minute TTL is just a backstop in
        // case a write happens outside Eloquent (e.g. tinker/raw SQL).
        $products = $isDefaultQuery
            ? Cache::remember(CatalogCache::PRODUCTS, now()->addMinutes(10), $fetch)
            : $fetch();

        $presented = $products->map(fn (Product $product) => $this->presentProduct($product));

        if (! $isDefaultQuery) {
            return ApiResponse::success($presented, 'Products fetched successfully');
        }

        return ApiResponse::cached($presented, $request, 'Products fetched successfully');
    }

    /**
     * Explicitly allow-lists the keys the catalog listing/detail response
     * actually needs — deliberately NOT done via Eloquent's `$hidden`
     * (tried once, reverted): Filament's EditAction/EditRecord populate
     * their forms from `$record->attributesToArray()`, which honors
     * `$hidden` too, so hiding e.g. `stock`/`brand_id` on the model itself
     * silently nulled them out on every Atlas product edit. Building the
     * array here instead leaves the model's own serialization untouched,
     * so Atlas keeps working, and the public/API shape is still trimmed.
     * itemType/categoryId are dropped — nothing in the app reads itemType,
     * and categoryId's only consumer (product_detail_screen.dart's
     * "similar products" fetch) now calls the dedicated similar() endpoint
     * above instead, which resolves the category server-side.
     */
    private function presentProduct(Product $product): array
    {
        $data = [
            'id' => $product->id,
            'name' => $product->name,
            'description' => $product->description,
            'sku' => $product->sku,
            'itemCode' => $product->item_code,
            'unit' => $product->unit,
            'parentId' => $product->parent_id,
            'variantLabel' => $product->variant_label,
            'price' => $product->price,
            'discountedPrice' => $product->discounted_price,
            'tags' => $product->tags,
            'images' => array_slice($product->images ?? [], 0, $this->maxProductImages()),
            'sortOrder' => $product->sort_order,
            'isActive' => $product->is_active,
            'isBestSeller' => $product->is_best_seller,
            'isLatest' => $product->is_latest,
            'isFreebie' => $product->is_freebie,
            'freebiePrice' => $product->freebie_price,
            'freebieMinOrderValue' => $product->freebie_min_order_value,
            'mfgDate' => $product->mfg_date?->toDateString(),
            'expiryDate' => $product->expiry_date?->toDateString(),
            'warningMessage' => $product->warning_message,
            'countryOfOrigin' => $product->country_of_origin,
            'variantsCount' => $this->variantsCount($product),
            'taxRate' => $product->tax_rate,
            'basePrice' => $product->base_price,
            'taxAmount' => $product->tax_amount,
            'hasVariants' => $product->has_variants,
            'displayName' => $product->display_name,
            'category' => $this->presentCategory($product->category),
            'brand' => $product->brand ? ['name' => $product->brand->name] : null,
        ];

        if ($product->relationLoaded('variants')) {
            $data['variants'] = $product->variants
                ->map(fn (Product $variant) => $this->presentProduct($variant))
                ->all();
        }

        return $data;
    }

    /**
     * Some products carry 6+ images (see StoreSetting::max_product_images,
     * Atlas > Settings > Catalog performance) — this only trims what's sent
     * in the API response; Atlas itself still reads $product->images
     * directly (unaffected) so every image stays editable there.
     */
    private function maxProductImages(): int
    {
        return $this->maxProductImages ??= max(1, (int) StoreSetting::current()->max_product_images);
    }

    private function variantsCount(Product $product): int
    {
        if (array_key_exists('variants_count', $product->getAttributes())) {
            return (int) $product->getAttributes()['variants_count'];
        }

        return $product->relationLoaded('variants')
            ? $product->variants->count()
            : $product->variants()->count();
    }

    private function presentCategory(?Category $category): ?array
    {
        return $category ? ['name' => $category->name, 'sortOrder' => $category->sort_order] : null;
    }

    /**
     * Mirrors ProductSortOption/sortProducts() on the client (see
     * sort_option.dart) — "latest"/"bestSeller" push flagged products first
     * via orderByDesc on the boolean flag, falling through to the same
     * sort_order/created_at tiebreak "recommended" uses so paging stays
     * stable (no duplicate/skipped rows across pages from ties).
     */
    private function applySort(Builder $query, string $sort): void
    {
        match ($sort) {
            'priceLowToHigh' => $query->orderBy('price'),
            'priceHighToLow' => $query->orderByDesc('price'),
            'nameAToZ' => $query->orderBy('name'),
            'nameZToA' => $query->orderByDesc('name'),
            'latest' => $query->orderByDesc('is_latest'),
            'bestSeller' => $query->orderByDesc('is_best_seller'),
            'discountLowToHigh' => $query->orderByRaw(self::DISCOUNT_SQL . ' ASC'),
            'discountHighToLow' => $query->orderByRaw(self::DISCOUNT_SQL . ' DESC'),
            default => null,
        };

        $query->orderBy('sort_order')->orderByDesc('created_at');
    }

    /**
     * Other products in the same category, resolved server-side from this
     * product's own id — the client no longer carries categoryId (trimmed
     * from presentProduct() below), so it can't look this up itself the
     * way it used to (passing its own categoryId into the `category`
     * filter on index()).
     */
    public function similar(string $id): JsonResponse
    {
        $product = Product::active()->find($id);
        if (! $product) {
            return ApiResponse::success([], 'Product not found');
        }

        $similar = Product::active()->whereNull('parent_id')
            ->with(['category', 'brand'])->withCount('variants')
            ->where('category_id', $product->category_id)
            ->where('id', '!=', $product->id)
            ->orderBy('sort_order')->orderByDesc('created_at')
            ->limit(12)
            ->get();

        return ApiResponse::success(
            $similar->map(fn (Product $p) => $this->presentProduct($p)),
            'Similar products fetched successfully',
        );
    }

    public function show(string $id): JsonResponse
    {
        $requested = Product::active()->find($id);
        if (! $requested) {
            return ApiResponse::success(null, 'Product not found');
        }

        // $id may be a variant's own id — every pack size is its own catalog
        // tile now (see index()), so this is the normal path, not an edge
        // case. Variants aren't siblings of each other, only children of the
        // family head, so resolve to the head first to always return the
        // full sibling list regardless of which family member was requested.
        $headId = $requested->parent_id ?? $requested->id;

        $product = Product::active()
            ->with(['category', 'brand', 'variants.category', 'variants.brand'])
            ->find($headId);

        return ApiResponse::success(
            $product ? $this->presentProduct($product) : null,
            $product ? 'Product fetched successfully' : 'Product not found',
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request, creating: true);

        $category = $this->resolveCategory($data['categoryId'] ?? null, $data['category'] ?? null);
        if (! $category) {
            return ApiResponse::success(null, 'Category not found');
        }

        $product = Product::create([
            'name' => $data['name'],
            'item_type' => $data['itemType'] ?? 'GOODS',
            'description' => $data['description'] ?? null,
            'sku' => $data['sku'] ?? null,
            'item_code' => $data['itemCode'] ?? null,
            'hsn_sac_code' => $data['hsnSacCode'] ?? null,
            'tax_rate_override' => $data['taxRateOverride'] ?? null,
            'brand_id' => $data['brandId'] ?? null,
            'unit' => $data['unit'] ?? null,
            'parent_id' => $data['parentId'] ?? null,
            'variant_label' => $data['variantLabel'] ?? null,
            'category_id' => $category->id,
            'price' => $data['price'],
            'discounted_price' => $data['discountedPrice'] ?? null,
            'purchase_price' => $data['purchasePrice'] ?? null,
            'part_no' => $data['partNo'] ?? null,
            'tags' => $data['tags'] ?? [],
            'stock' => $data['stock'],
            'images' => UploadPath::normalizeMany($data['images'] ?? []),
            'sort_order' => $data['sortOrder'] ?? 0,
            'is_best_seller' => $data['isBestSeller'] ?? false,
            'is_latest' => $data['isLatest'] ?? false,
            'is_freebie' => $data['isFreebie'] ?? false,
            'freebie_price' => $data['freebiePrice'] ?? 1,
            'freebie_min_order_value' => $data['freebieMinOrderValue'] ?? 0,
            'mfg_date' => $data['mfgDate'] ?? null,
            'expiry_date' => $data['expiryDate'] ?? null,
            'warning_message' => $data['warningMessage'] ?? null,
            'country_of_origin' => $data['countryOfOrigin'] ?? null,
        ]);

        return ApiResponse::success($product->load(['category', 'brand']), 'Product created successfully');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $product = Product::find($id);
        if (! $product) {
            return ApiResponse::success(null, 'Product not found');
        }

        $data = $this->validated($request, creating: false, ignoreId: $id);

        foreach (['name', 'description', 'price', 'stock'] as $field) {
            if (array_key_exists($field, $data)) {
                $product->{$field} = $data[$field];
            }
        }
        $passthrough = [
            'itemType' => 'item_type',
            'sku' => 'sku',
            'itemCode' => 'item_code',
            'hsnSacCode' => 'hsn_sac_code',
            'brandId' => 'brand_id',
            'taxRateOverride' => 'tax_rate_override',
            'unit' => 'unit',
            'parentId' => 'parent_id',
            'variantLabel' => 'variant_label',
            'purchasePrice' => 'purchase_price',
            'partNo' => 'part_no',
            'isBestSeller' => 'is_best_seller',
            'isLatest' => 'is_latest',
            'isFreebie' => 'is_freebie',
            'freebiePrice' => 'freebie_price',
            'freebieMinOrderValue' => 'freebie_min_order_value',
            'mfgDate' => 'mfg_date',
            'expiryDate' => 'expiry_date',
            'warningMessage' => 'warning_message',
            'countryOfOrigin' => 'country_of_origin',
        ];
        foreach ($passthrough as $requestKey => $column) {
            if (array_key_exists($requestKey, $data)) {
                $product->{$column} = $data[$requestKey];
            }
        }
        if (array_key_exists('discountedPrice', $data)) {
            $product->discounted_price = $data['discountedPrice'];
        }
        if (array_key_exists('sortOrder', $data)) {
            $product->sort_order = $data['sortOrder'] ?? 0;
        }
        if (array_key_exists('images', $data)) {
            $product->images = UploadPath::normalizeMany($data['images'] ?? []);
        }
        if (array_key_exists('tags', $data)) {
            $product->tags = $data['tags'] ?? [];
        }
        if (! empty($data['categoryId']) || ! empty($data['category'])) {
            $category = $this->resolveCategory($data['categoryId'] ?? null, $data['category'] ?? null);
            if ($category) {
                $product->category_id = $category->id;
            }
        }

        $product->save();

        return ApiResponse::success($product->load(['category', 'brand']), 'Product updated successfully');
    }

    public function destroy(string $id): JsonResponse
    {
        $product = Product::find($id);
        if (! $product) {
            return ApiResponse::success(null, 'Product not found');
        }

        $product->delete();

        return ApiResponse::success(null, 'Product deleted successfully');
    }

    /**
     * Admin forms send numbers as strings and an empty string for "clear this".
     * '' → null for discountedPrice (nullable), '' → 0/unchanged for sortOrder.
     */
    private function validated(Request $request, bool $creating, ?string $ignoreId = null): array
    {
        $rules = [
            'name' => [$creating ? 'required' : 'sometimes', 'string'],
            'itemType' => ['sometimes', 'nullable', 'string', 'in:GOODS,SERVICE'],
            'description' => ['sometimes', 'nullable', 'string'],
            'sku' => [
                'sometimes', 'nullable', 'string',
                Rule::unique('products', 'sku')->ignore($ignoreId),
            ],
            'itemCode' => ['sometimes', 'nullable', 'string'],
            'hsnSacCode' => ['sometimes', 'nullable', 'string'],
            'taxRateOverride' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'brandId' => ['sometimes', 'nullable', 'integer', 'exists:brands,id'],
            'unit' => ['sometimes', 'nullable', 'string'],
            'parentId' => [
                'sometimes', 'nullable', 'integer',
                Rule::exists('products', 'id')->whereNull('parent_id'),
                Rule::notIn([$ignoreId]),
            ],
            'variantLabel' => ['sometimes', 'nullable', 'string', 'max:255'],
            'category' => ['sometimes', 'nullable', 'string'],
            'categoryId' => ['sometimes', 'nullable', 'integer'],
            'price' => [$creating ? 'required' : 'sometimes', 'numeric', 'min:0'],
            'discountedPrice' => [$creating ? 'required' : 'sometimes', 'numeric', 'min:0'],
            'purchasePrice' => ['sometimes', 'nullable'],
            'partNo' => ['sometimes', 'nullable', 'string'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string'],
            'stock' => [$creating ? 'required' : 'sometimes', 'integer', 'min:0'],
            'images' => ['sometimes', 'array'],
            'images.*' => ['string'],
            'sortOrder' => ['sometimes', 'nullable'],
            'isBestSeller' => ['sometimes', 'boolean'],
            'isLatest' => ['sometimes', 'boolean'],
            'isFreebie' => ['sometimes', 'boolean'],
            'freebiePrice' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'freebieMinOrderValue' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'mfgDate' => ['sometimes', 'nullable', 'date'],
            'expiryDate' => ['sometimes', 'nullable', 'date', 'after_or_equal:mfgDate'],
            'warningMessage' => ['sometimes', 'nullable', 'string'],
            'countryOfOrigin' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];

        $data = $request->validate($rules);

        foreach (['discountedPrice', 'purchasePrice', 'taxRateOverride'] as $nullableNumber) {
            if (array_key_exists($nullableNumber, $data)) {
                $data[$nullableNumber] = ($data[$nullableNumber] === '' || $data[$nullableNumber] === null)
                    ? null
                    : (float) $data[$nullableNumber];
            }
        }
        if (array_key_exists('sortOrder', $data)) {
            $data['sortOrder'] = ($data['sortOrder'] === '' || $data['sortOrder'] === null)
                ? null
                : (int) $data['sortOrder'];
        }
        if (array_key_exists('parentId', $data)) {
            $data['parentId'] = ($data['parentId'] === '' || $data['parentId'] === null)
                ? null
                : (int) $data['parentId'];
        }

        return $data;
    }

    private function resolveCategory(?string $categoryId, ?string $slugOrName): ?Category
    {
        if ($categoryId) {
            return Category::find($categoryId);
        }

        if (! $slugOrName) {
            return null;
        }

        return Category::where('slug', $slugOrName)->first();
    }
}
