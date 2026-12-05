<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Cached (invalidated from Product/Category/Brand model events, see
        // CatalogCache) so a basic shared-hosting DB connection pool isn't
        // hit on every app open — the 10-minute TTL is just a backstop in
        // case a write happens outside Eloquent (e.g. tinker/raw SQL).
        $products = Cache::remember(CatalogCache::PRODUCTS, now()->addMinutes(10), function () {
            // Variant children (parent_id set — e.g. "Aata 10kg" under "Aata
            // 5kg") are hidden from the main catalog listing: the app surfaces
            // them as a pack-size picker on the parent's own detail page
            // instead (see show() below), not as separate catalog entries.
            return Product::active()->whereNull('parent_id')->with(['category', 'brand'])
                ->withCount('variants')
                ->orderBy('sort_order')
                ->orderByDesc('created_at')
                ->get();
        });

        return ApiResponse::cached($products, $request, 'Products fetched successfully');
    }

    public function show(string $id): JsonResponse
    {
        $product = Product::active()
            ->with(['category', 'brand', 'variants.category', 'variants.brand'])
            ->find($id);

        return ApiResponse::success(
            $product,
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
