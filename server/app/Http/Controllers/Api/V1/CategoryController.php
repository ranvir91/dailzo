<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\ApiResponse;
use App\Support\CatalogCache;
use App\Support\UploadPath;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        // Cached (invalidated from Category model events, see CatalogCache)
        // so a basic shared-hosting DB connection pool isn't hit on every
        // app open — the 10-minute TTL is just a backstop.
        $categories = Cache::remember(CatalogCache::CATEGORIES, now()->addMinutes(10), function () {
            return Category::orderBy('sort_order')
                ->orderByDesc('created_at')
                ->get();
        });

        $presented = $categories->map(fn (Category $category) => $this->present($category));

        return ApiResponse::cached($presented, $request, 'Categories fetched successfully');
    }

    /**
     * The filter rail/icons need id/slug/iconUrl — only description, taxRate,
     * isActive and timestamps (admin-only, never read by the app) are
     * trimmed. Built explicitly here rather than via Eloquent `$hidden`
     * (tried once, reverted): Filament's EditAction populates its edit form
     * from `$record->attributesToArray()`, which honors `$hidden` too, so
     * hiding isActive/description on the model itself silently nulled them
     * out on every Atlas category edit.
     */
    private function present(Category $category): array
    {
        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'iconUrl' => $category->icon_url,
            'name' => $category->name,
            'sortOrder' => $category->sort_order,
        ];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string'],
            'iconUrl' => ['sometimes', 'nullable', 'string'],
            'description' => ['sometimes', 'nullable', 'string'],
            'sortOrder' => ['sometimes', 'nullable'],
        ]);

        $category = Category::create([
            'name' => $data['name'],
            'slug' => Str::slug($data['name']),
            'icon_url' => UploadPath::normalize($data['iconUrl'] ?? null),
            'description' => $data['description'] ?? null,
            'sort_order' => $this->intOrNull($data['sortOrder'] ?? null) ?? 0,
        ]);

        return ApiResponse::success($category, 'Category created successfully');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $category = Category::find($id);
        if (! $category) {
            return ApiResponse::success(null, 'Category not found');
        }

        $data = $request->validate([
            'name' => ['sometimes', 'string'],
            'iconUrl' => ['sometimes', 'nullable', 'string'],
            'description' => ['sometimes', 'nullable', 'string'],
            'isActive' => ['sometimes', 'boolean'],
            'sortOrder' => ['sometimes', 'nullable'],
        ]);

        if (array_key_exists('name', $data)) {
            $category->name = $data['name'];
            $category->slug = Str::slug($data['name']);
        }
        if (array_key_exists('iconUrl', $data)) {
            $category->icon_url = UploadPath::normalize($data['iconUrl']);
        }
        if (array_key_exists('description', $data)) {
            $category->description = $data['description'];
        }
        if (array_key_exists('isActive', $data)) {
            $category->is_active = $data['isActive'];
        }
        if (array_key_exists('sortOrder', $data)) {
            $category->sort_order = $this->intOrNull($data['sortOrder']) ?? 0;
        }

        $category->save();

        return ApiResponse::success($category, 'Category updated successfully');
    }

    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $category = Category::find($id);
        if (! $category) {
            return ApiResponse::success(null, 'Category not found');
        }

        $data = $request->validate(['isActive' => ['required', 'boolean']]);
        $category->update(['is_active' => $data['isActive']]);

        return ApiResponse::success(
            $category,
            $data['isActive'] ? 'Category activated successfully' : 'Category deactivated successfully',
        );
    }

    public function destroy(string $id): JsonResponse
    {
        $category = Category::find($id);
        if (! $category) {
            return ApiResponse::success(null, 'Category not found');
        }

        $category->delete();

        return ApiResponse::success(null, 'Category deleted successfully');
    }

    private function intOrNull(mixed $value): ?int
    {
        return ($value === '' || $value === null) ? null : (int) $value;
    }
}
