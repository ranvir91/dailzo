<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Support\ImageBackground;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImageBackgroundTest extends TestCase
{
    use RefreshDatabase;

    /** A 10x10 PNG, fully transparent except a 4x4 solid red block in the top-left corner. */
    private function makeTransparentPng(): string
    {
        $image = imagecreatetruecolor(10, 10);
        imagesavealpha($image, true);
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefill($image, 0, 0, $transparent);
        $red = imagecolorallocate($image, 255, 0, 0);
        imagefilledrectangle($image, 0, 0, 3, 3, $red);

        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    public function test_it_flattens_transparent_padding_to_white(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/padded.png', $this->makeTransparentPng());

        ImageBackground::flattenToWhite('web', 'uploads/padded.png');

        $result = imagecreatefrompng(Storage::disk('web')->path('uploads/padded.png'));

        // What was transparent is now opaque white.
        $corner = imagecolorat($result, 9, 9);
        $this->assertSame([255, 255, 255], [
            ($corner >> 16) & 0xFF, ($corner >> 8) & 0xFF, $corner & 0xFF,
        ]);

        // The actual image content (the red block) survives untouched.
        $red = imagecolorat($result, 1, 1);
        $this->assertSame([255, 0, 0], [
            ($red >> 16) & 0xFF, ($red >> 8) & 0xFF, $red & 0xFF,
        ]);

        imagedestroy($result);
    }

    public function test_it_is_a_no_op_for_a_missing_file(): void
    {
        Storage::fake('web');

        // Simply must not throw.
        ImageBackground::flattenToWhite('web', 'uploads/does-not-exist.png');
        $this->assertTrue(true);
    }

    public function test_flatten_many_processes_every_path(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/a.png', $this->makeTransparentPng());
        Storage::disk('web')->put('uploads/b.png', $this->makeTransparentPng());

        ImageBackground::flattenManyToWhite('web', ['uploads/a.png', 'uploads/b.png']);

        foreach (['uploads/a.png', 'uploads/b.png'] as $path) {
            $result = imagecreatefrompng(Storage::disk('web')->path($path));
            $corner = imagecolorat($result, 9, 9);
            $this->assertSame(255, $corner & 0xFF);
            imagedestroy($result);
        }
    }

    public function test_saving_a_product_flattens_its_images_to_white(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/product.png', $this->makeTransparentPng());

        Product::factory()->create(['images' => ['uploads/product.png']]);

        $result = imagecreatefrompng(Storage::disk('web')->path('uploads/product.png'));
        $corner = imagecolorat($result, 9, 9);
        $this->assertSame(255, $corner & 0xFF);
        imagedestroy($result);
    }

    public function test_saving_a_category_flattens_its_icon_to_white(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/category.png', $this->makeTransparentPng());

        Category::factory()->create(['icon_url' => 'uploads/category.png']);

        $result = imagecreatefrompng(Storage::disk('web')->path('uploads/category.png'));
        $corner = imagecolorat($result, 9, 9);
        $this->assertSame(255, $corner & 0xFF);
        imagedestroy($result);
    }
}
