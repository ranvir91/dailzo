<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Atlas's product/category image uploads are resized client-side with
 * "contain" (see ProductResource/CategoryResource) so nothing gets cropped —
 * but that pads whatever space is left over with transparency. This flattens
 * that padding (and any other transparency) onto a white background, in
 * place, on whatever disk the file was already saved to. A no-op for a file
 * that has no alpha channel (plain JPEGs) or isn't a supported image type.
 */
class ImageBackground
{
    public static function flattenToWhite(string $disk, string $path): void
    {
        $absolutePath = Storage::disk($disk)->path($path);

        if (! is_file($absolutePath)) {
            return;
        }

        $info = @getimagesize($absolutePath);
        if (! $info) {
            return;
        }

        [$width, $height, $type] = $info;

        $source = match ($type) {
            IMAGETYPE_PNG => @imagecreatefrompng($absolutePath),
            IMAGETYPE_GIF => @imagecreatefromgif($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : null,
            default => null, // JPEGs etc. have no alpha channel — nothing to flatten.
        };

        if (! $source) {
            return;
        }

        $canvas = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, false);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        imagedestroy($source);

        match ($type) {
            IMAGETYPE_PNG => imagepng($canvas, $absolutePath),
            IMAGETYPE_GIF => imagegif($canvas, $absolutePath),
            IMAGETYPE_WEBP => imagewebp($canvas, $absolutePath),
        };
        imagedestroy($canvas);
    }

    /** @param array<int, string> $paths */
    public static function flattenManyToWhite(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            static::flattenToWhite($disk, $path);
        }
    }
}
