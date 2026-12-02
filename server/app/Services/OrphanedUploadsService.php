<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Finds and deletes files under public/uploads that no product image or
 * category icon references. Products/categories are looked up withTrashed()
 * — a soft-deleted row can still be restored, so its images stay "in use"
 * until it's actually gone (see Product::booted()'s forceDeleted hook).
 */
class OrphanedUploadsService
{
    /**
     * @return Collection<int, array{path: string, name: string, size: int, modifiedAt: int, url: string}>
     */
    public function find(): Collection
    {
        $referenced = Product::withTrashed()->pluck('images')
            ->flatten()
            ->merge(Category::withTrashed()->pluck('icon_url'))
            ->filter()
            ->map(fn (string $path) => basename($path))
            ->unique();

        return collect(Storage::disk('uploads')->files())
            // Dotfiles (.gitkeep keeping the empty dir tracked, .htaccess
            // setting the CORS header for this directory) aren't uploads.
            ->reject(fn (string $file) => str_starts_with(basename($file), '.'))
            ->reject(fn (string $file) => $referenced->contains(basename($file)))
            ->map(fn (string $file) => [
                'path' => $file,
                'name' => basename($file),
                'size' => Storage::disk('uploads')->size($file),
                'modifiedAt' => Storage::disk('uploads')->lastModified($file),
                'url' => Storage::disk('uploads')->url($file),
            ])
            ->values();
    }

    /**
     * @param  array<int, string>  $paths  Paths relative to the 'uploads' disk, as returned by find().
     */
    public function delete(array $paths): int
    {
        if ($paths === []) {
            return 0;
        }

        Storage::disk('uploads')->delete($paths);

        return count($paths);
    }
}
