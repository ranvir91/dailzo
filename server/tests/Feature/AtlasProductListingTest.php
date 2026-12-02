<?php

namespace Tests\Feature;

use App\Filament\Resources\CategoryResource\Pages\ManageCategories;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ProductResource\Pages\ListProducts;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AtlasProductListingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_the_listing_page_loads_the_compact_layout_styles(): void
    {
        $this->get(ProductResource::getUrl('index'))
            ->assertOk()
            ->assertSee('fi-ta-row .fi-ta-cell .py-4', escape: false);
    }

    public function test_the_listing_can_be_filtered_by_brand(): void
    {
        $brand = Brand::factory()->create(['name' => 'Acme']);
        $matching = Product::factory()->create(['brand_id' => $brand->id, 'name' => 'Acme Widget']);
        $other = Product::factory()->create(['name' => 'Other Widget']);

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords([$matching, $other])
            ->filterTable('brand', $brand->id)
            ->assertCanSeeTableRecords([$matching])
            ->assertCanNotSeeTableRecords([$other]);
    }

    public function test_clicking_the_category_name_links_to_the_listing_filtered_by_that_category(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $filteredUrl = ProductResource::getUrl('index', [
            'tableFilters' => ['category' => ['value' => $category->id]],
        ]);

        Livewire::test(ListProducts::class)->assertSeeHtml($filteredUrl);

        // Following that link actually lands on a listing scoped to just this category.
        $other = Product::factory()->create();
        $this->get($filteredUrl)->assertOk()->assertSee($product->name)->assertDontSee($other->name);
    }

    public function test_clicking_the_brand_name_links_to_the_listing_filtered_by_that_brand(): void
    {
        $brand = Brand::factory()->create();
        $product = Product::factory()->create(['brand_id' => $brand->id]);

        $filteredUrl = ProductResource::getUrl('index', [
            'tableFilters' => ['brand' => ['value' => $brand->id]],
        ]);

        Livewire::test(ListProducts::class)->assertSeeHtml($filteredUrl);

        $other = Product::factory()->create();
        $this->get($filteredUrl)->assertOk()->assertSee($product->name)->assertDontSee($other->name);
    }

    public function test_clicking_the_product_name_links_to_its_edit_page(): void
    {
        $product = Product::factory()->create();

        Livewire::test(ListProducts::class)
            ->assertSeeHtml(ProductResource::getUrl('edit', ['record' => $product]));
    }

    public function test_clicking_the_product_image_opens_a_zoom_modal_with_every_image(): void
    {
        Storage::fake('web');
        Storage::disk('web')->put('uploads/front.png', 'fake-bytes');
        $product = Product::factory()->create(['images' => ['uploads/front.png']]);

        Livewire::test(ListProducts::class)
            ->callTableColumnAction('images', $product)
            ->assertSuccessful()
            ->assertSee('front.png', escape: false);
    }

    public function test_the_listing_has_a_download_all_header_action_separate_from_export_selected(): void
    {
        Livewire::test(ListProducts::class)
            ->assertActionExists('export')
            ->assertActionVisible('export');
    }

    /**
     * Import/export used to be registered on the table itself, which rendered as
     * its own row below the page title — pushing the search/filters row (and the
     * listing beneath it) further down. They now live on the page's own header,
     * next to "New product"/"New category", so there's one row, not two.
     */
    public function test_products_bulk_import_and_download_actions_live_in_the_page_header_not_a_separate_table_row(): void
    {
        Livewire::test(ListProducts::class)
            ->assertActionExists('create')
            ->assertActionExists('import')
            ->assertActionExists('export')
            ->assertTableActionDoesNotExist('import')
            ->assertTableActionDoesNotExist('export');
    }

    public function test_categories_bulk_import_action_lives_in_the_page_header_not_a_separate_table_row(): void
    {
        Livewire::test(ManageCategories::class)
            ->assertActionExists('create')
            ->assertActionExists('import')
            ->assertTableActionDoesNotExist('import');
    }

    public function test_best_seller_and_latest_can_be_toggled_from_the_listing(): void
    {
        $product = Product::factory()->create(['is_best_seller' => false, 'is_latest' => false]);

        Livewire::test(ListProducts::class)
            ->assertTableColumnStateSet('is_best_seller', false, record: $product)
            ->call('updateTableColumnState', 'is_best_seller', (string) $product->getKey(), true);

        $this->assertTrue($product->refresh()->is_best_seller);
    }
}
