<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Stamps the brand mark onto newly-uploaded product images (see
 * Product::booted()'s `saving` hook, which only ever calls this with paths
 * that are new in that save — this class itself has no idea which paths
 * were already stamped before, so it must never be handed an already-
 * processed path a second time).
 *
 * `imagecopymerge()` is deliberately not used here — it's well known to
 * corrupt semi-transparent sources once you pass anything less than 100%,
 * because it ignores the source's own alpha channel. Instead, the logo's
 * alpha channel is scaled down by hand (a small loop over the logo's own,
 * much smaller, canvas) and then composited with a plain `imagecopy()` onto
 * a destination that has alpha blending turned on — the standard correct
 * way to draw a translucent, alpha-channel source in GD.
 */
class ImageWatermark
{
    /** 0 (invisible) .. 1 (fully opaque). */
    public const OPACITY = 0.4;

    /** The logo's width as a fraction of the image it's stamped onto. */
    public const WIDTH_RATIO = 0.18;

    /** Gap from each edge, as a fraction of the image's width. */
    public const MARGIN_RATIO = 0.03;

    /** @param array<int, string> $paths */
    public static function stampMany(string $disk, array $paths): void
    {
        foreach ($paths as $path) {
            static::stampOne($disk, $path);
        }
    }

    public static function stampOne(string $disk, string $path): void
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

        $destination = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($absolutePath),
            IMAGETYPE_PNG => @imagecreatefrompng($absolutePath),
            IMAGETYPE_GIF => @imagecreatefromgif($absolutePath),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absolutePath) : null,
            default => null,
        };

        if (! $destination) {
            return;
        }

        $logo = static::buildScaledLogo($width);
        if (! $logo) {
            imagedestroy($destination);

            return;
        }

        imagepalettetotruecolor($destination);

        $logoWidth = imagesx($logo);
        $logoHeight = imagesy($logo);
        $margin = max(2, (int) round($width * self::MARGIN_RATIO));
        $destX = max(0, $width - $logoWidth - $margin);
        $destY = $margin;

        imagealphablending($destination, true);
        imagecopy($destination, $logo, $destX, $destY, 0, 0, $logoWidth, $logoHeight);
        imagedestroy($logo);

        match ($type) {
            IMAGETYPE_JPEG => imagejpeg($destination, $absolutePath, 90),
            IMAGETYPE_PNG => imagepng($destination, $absolutePath),
            IMAGETYPE_GIF => imagegif($destination, $absolutePath),
            IMAGETYPE_WEBP => imagewebp($destination, $absolutePath),
        };
        imagedestroy($destination);
    }

    /**
     * Resizes the source logo to fit WIDTH_RATIO of the target image width
     * (preserving its own aspect ratio) and scales its alpha channel down
     * by OPACITY, so even the logo's fully-opaque pixels end up only
     * OPACITY-opaque once composited.
     */
    private static function buildScaledLogo(int $targetImageWidth): ?\GdImage
    {
        $logoPath = static::logoPath();
        if (! is_file($logoPath)) {
            return null;
        }

        $source = @imagecreatefrompng($logoPath);
        if (! $source) {
            return null;
        }

        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);

        $logoWidth = max(1, (int) round($targetImageWidth * self::WIDTH_RATIO));
        $logoHeight = max(1, (int) round($logoWidth * $sourceHeight / $sourceWidth));

        $logo = imagecreatetruecolor($logoWidth, $logoHeight);
        imagealphablending($logo, false);
        imagesavealpha($logo, true);
        $transparent = imagecolorallocatealpha($logo, 0, 0, 0, 127);
        imagefill($logo, 0, 0, $transparent);
        imagecopyresampled($logo, $source, 0, 0, 0, 0, $logoWidth, $logoHeight, $sourceWidth, $sourceHeight);
        imagedestroy($source);

        for ($y = 0; $y < $logoHeight; $y++) {
            for ($x = 0; $x < $logoWidth; $x++) {
                $rgba = imagecolorat($logo, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F; // 0 = opaque .. 127 = fully transparent
                $opacity = 1 - ($alpha / 127);
                $scaledOpacity = $opacity * self::OPACITY;
                $newAlpha = (int) round(127 * (1 - $scaledOpacity));

                $color = imagecolorallocatealpha(
                    $logo,
                    ($rgba >> 16) & 0xFF,
                    ($rgba >> 8) & 0xFF,
                    $rgba & 0xFF,
                    $newAlpha,
                );
                imagesetpixel($logo, $x, $y, $color);
            }
        }

        return $logo;
    }

    private static function logoPath(): string
    {
        return resource_path('branding/watermark-logo.png');
    }
}
