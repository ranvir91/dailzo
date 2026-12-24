<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Support\ImageWatermark;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageWatermarkTest extends TestCase
{
    use RefreshDatabase;

    /** A solid-color, fully opaque PNG — stands in for a real (already-flattened) product photo. */
    private function makeSolidPng(int $width, int $height, array $rgb): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, $rgb[0], $rgb[1], $rgb[2]);
        imagefill($image, 0, 0, $color);

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /** Where ImageWatermark::stampOne() places the logo's center, for a $width x $height image. */
    private function watermarkCenter(int $width): array
    {
        $logoWidth = max(1, (int) round($width * ImageWatermark::WIDTH_RATIO));
        $margin = max(2, (int) round($width * ImageWatermark::MARGIN_RATIO));
        $destX = max(0, $width - $logoWidth - $margin);
        $destY = $margin;

        return [$destX + intdiv($logoWidth, 2), $destY + intdiv($logoWidth, 2)];
    }

    private function rgbAt(string $absolutePath, int $x, int $y): array
    {
        $image = imagecreatefrompng($absolutePath);
        $color = imagecolorat($image, $x, $y);
        imagedestroy($image);

        return [($color >> 16) & 0xFF, ($color >> 8) & 0xFF, $color & 0xFF];
    }

    public function test_it_stamps_a_watermark_in_the_top_right_corner(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/photo.png', $this->makeSolidPng(200, 200, [0, 0, 255]));

        ImageWatermark::stampOne('web', 'uploads/photo.png');

        $absolutePath = Storage::disk('web')->path('uploads/photo.png');
        [$cx, $cy] = $this->watermarkCenter(200);

        // The logo's center lands on non-background color...
        $this->assertNotSame([0, 0, 255], $this->rgbAt($absolutePath, $cx, $cy));

        // ...but the rest of the image is untouched.
        $this->assertSame([0, 0, 255], $this->rgbAt($absolutePath, 5, 5));
        $this->assertSame([0, 0, 255], $this->rgbAt($absolutePath, 100, 100));
    }

    public function test_it_is_a_no_op_for_a_missing_file(): void
    {
        Storage::fake('web');

        // Simply must not throw.
        ImageWatermark::stampOne('web', 'uploads/does-not-exist.png');
        $this->assertTrue(true);
    }

    public function test_stamp_many_processes_every_path(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/a.png', $this->makeSolidPng(200, 200, [0, 0, 255]));
        Storage::disk('web')->put('uploads/b.png', $this->makeSolidPng(200, 200, [0, 0, 255]));

        ImageWatermark::stampMany('web', ['uploads/a.png', 'uploads/b.png']);

        [$cx, $cy] = $this->watermarkCenter(200);
        foreach (['uploads/a.png', 'uploads/b.png'] as $path) {
            $this->assertNotSame(
                [0, 0, 255],
                $this->rgbAt(Storage::disk('web')->path($path), $cx, $cy),
            );
        }
    }

    public function test_saving_a_product_watermarks_only_newly_added_images(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/a.png', $this->makeSolidPng(200, 200, [0, 0, 255]));

        $product = Product::factory()->create(['images' => ['uploads/a.png']]);

        [$cx, $cy] = $this->watermarkCenter(200);
        $pathA = Storage::disk('web')->path('uploads/a.png');
        $afterFirstSave = $this->rgbAt($pathA, $cx, $cy);
        $this->assertNotSame([0, 0, 255], $afterFirstSave);

        // Add a second image alongside the first — the `images` array is dirty again.
        Storage::disk('web')->put('uploads/b.png', $this->makeSolidPng(200, 200, [0, 0, 255]));
        $product->update(['images' => ['uploads/a.png', 'uploads/b.png']]);

        // "a" was already stamped — it must come out byte-for-pixel identical, not double-stamped.
        $afterSecondSave = $this->rgbAt($pathA, $cx, $cy);
        $this->assertSame($afterFirstSave, $afterSecondSave);

        // "b" is new in this save, so it gets its own stamp.
        $pathB = Storage::disk('web')->path('uploads/b.png');
        $this->assertNotSame([0, 0, 255], $this->rgbAt($pathB, $cx, $cy));
    }
}
