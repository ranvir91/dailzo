<?php

namespace Tests\Feature;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CatalogApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_are_public_and_camel_cased(): void
    {
        $product = Product::factory()->create(['discounted_price' => 40, 'sort_order' => 1]);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.discountedPrice', '40.00')
            ->assertJsonPath('data.0.sortOrder', 1)
            ->assertJsonPath('data.0.category.name', $product->category->name);
    }

    public function test_products_endpoint_returns_an_etag_and_a_304_when_the_client_already_has_it(): void
    {
        Product::factory()->create();

        $first = $this->getJson('/api/v1/products')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/v1/products')
            ->assertStatus(304);
    }

    public function test_products_etag_changes_once_a_product_is_edited(): void
    {
        $product = Product::factory()->create(['name' => 'Before']);

        $etag = $this->getJson('/api/v1/products')->assertOk()->headers->get('ETag');

        $this->actingAsUser(User::factory()->admin()->create())
            ->patchJson("/api/v1/products/{$product->id}", ['name' => 'After'])
            ->assertOk();

        // A stale If-None-Match from before the edit must not short-circuit
        // to a 304 — the client needs the fresh payload (see
        // Product::booted()'s saved/deleted hooks invalidating CatalogCache).
        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'After');
    }

    public function test_categories_endpoint_also_supports_etag_304(): void
    {
        Category::factory()->create();

        $etag = $this->getJson('/api/v1/categories')->assertOk()->headers->get('ETag');

        $this->withHeaders(['If-None-Match' => $etag])
            ->getJson('/api/v1/categories')
            ->assertStatus(304);
    }

    public function test_creating_a_product_requires_an_admin(): void
    {
        $payload = ['name' => 'X', 'price' => 10, 'discountedPrice' => 10, 'stock' => 5, 'category' => Category::factory()->create()->slug];

        $this->postJson('/api/v1/products', $payload)->assertUnauthorized();

        $this->actingAsUser(User::factory()->create())
            ->postJson('/api/v1/products', $payload)
            ->assertForbidden()
            ->assertJsonPath('message', 'Admin access required');

        $this->actingAsUser(User::factory()->admin()->create())
            ->postJson('/api/v1/products', $payload)
            ->assertOk()
            ->assertJsonPath('data.name', 'X');

        $this->assertDatabaseHas('products', ['name' => 'X']);
    }

    public function test_deleting_a_product_soft_deletes_it(): void
    {
        $product = Product::factory()->create();

        $this->actingAsUser(User::factory()->admin()->create())
            ->deleteJson("/api/v1/products/{$product->id}")
            ->assertOk();

        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->getJson('/api/v1/products')->assertJsonCount(0, 'data');
    }

    public function test_inactive_products_are_hidden_from_the_public_catalog(): void
    {
        $active = Product::factory()->create(['is_active' => true]);
        $inactive = Product::factory()->create(['is_active' => false]);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->getJson("/api/v1/products/{$active->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $active->id);

        $this->getJson("/api/v1/products/{$inactive->id}")
            ->assertOk()
            ->assertJsonPath('data', null);
    }

    public function test_pack_size_variants_are_hidden_from_the_listing_but_embedded_in_their_parents_show(): void
    {
        $category = Category::factory()->create();
        $parent = Product::factory()->create([
            'category_id' => $category->id, 'name' => 'Aata 5kg', 'price' => 300,
        ]);
        $variant = Product::factory()->create([
            'category_id' => $category->id, 'name' => 'Aata 10kg', 'price' => 580,
            'parent_id' => $parent->id, 'variant_label' => '10kg',
        ]);

        $listing = $this->getJson('/api/v1/products')->assertOk()->json('data');
        $this->assertCount(1, $listing);
        $this->assertSame($parent->id, $listing[0]['id']);
        $this->assertTrue($listing[0]['hasVariants']);

        $this->getJson("/api/v1/products/{$parent->id}")
            ->assertOk()
            ->assertJsonPath('data.hasVariants', true)
            ->assertJsonPath('data.variants.0.id', $variant->id)
            ->assertJsonPath('data.variants.0.variantLabel', '10kg')
            ->assertJsonPath('data.variants.0.price', '580.00');
    }

    public function test_a_standalone_product_reports_no_variants_in_the_listing(): void
    {
        $product = Product::factory()->create();

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.hasVariants', false);
    }

    public function test_creating_a_product_as_a_pack_size_variant_requires_the_parent_to_be_standalone(): void
    {
        $category = Category::factory()->create();
        $grandparent = Product::factory()->create(['category_id' => $category->id]);
        $existingVariant = Product::factory()->create([
            'category_id' => $category->id, 'parent_id' => $grandparent->id,
        ]);

        $this->actingAsUser(User::factory()->admin()->create())
            ->postJson('/api/v1/products', [
                'name' => 'Another Variant',
                'price' => 100,
                'stock' => 5,
                'categoryId' => $category->id,
                'parentId' => $existingVariant->id,
            ])
            ->assertStatus(422);
    }

    public function test_a_product_cannot_be_its_own_parent_variant(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $this->actingAsUser(User::factory()->admin()->create())
            ->patchJson("/api/v1/products/{$product->id}", ['parentId' => $product->id])
            ->assertStatus(422);
    }

    public function test_category_status_toggle(): void
    {
        $category = Category::factory()->create(['is_active' => true]);

        $this->actingAsUser(User::factory()->admin()->create())
            ->patchJson("/api/v1/categories/{$category->id}/status", ['isActive' => false])
            ->assertOk()
            ->assertJsonPath('message', 'Category deactivated successfully')
            ->assertJsonPath('data.isActive', false);
    }

    public function test_product_tax_breakdown_is_split_from_its_category_rate(): void
    {
        $category = Category::factory()->create(['tax_rate' => 18]);
        $product = Product::factory()->create(['category_id' => $category->id, 'price' => 1200]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.taxRate', 18)
            ->assertJsonPath('data.basePrice', 1016.95)
            ->assertJsonPath('data.taxAmount', 183.05);
    }

    public function test_a_products_own_tax_rate_override_wins_over_its_categorys_rate(): void
    {
        // e.g. a medicated soap (18%) sitting in a "Personal care" category that's
        // normally 5% for everything else in it.
        $category = Category::factory()->create(['tax_rate' => 5]);
        $product = Product::factory()->create([
            'category_id' => $category->id, 'price' => 1180, 'tax_rate_override' => 18,
        ]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.taxRate', 18)
            ->assertJsonPath('data.basePrice', 1000)
            ->assertJsonPath('data.taxAmount', 180);
    }

    public function test_a_product_without_an_override_still_inherits_its_categorys_rate(): void
    {
        $category = Category::factory()->create(['tax_rate' => 5]);
        $product = Product::factory()->create(['category_id' => $category->id, 'price' => 1200, 'tax_rate_override' => null]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.taxRate', 5);
    }

    public function test_updating_a_product_can_set_and_clear_its_tax_rate_override(): void
    {
        $category = Category::factory()->create(['tax_rate' => 5]);
        $product = Product::factory()->create(['category_id' => $category->id]);
        $admin = User::factory()->admin()->create();

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/products/{$product->id}", ['taxRateOverride' => 18])
            ->assertOk()
            ->assertJsonPath('data.taxRate', 18);
        $this->assertSame('18.00', (string) $product->refresh()->tax_rate_override);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/products/{$product->id}", ['taxRateOverride' => ''])
            ->assertOk()
            ->assertJsonPath('data.taxRate', 5);
        $this->assertNull($product->refresh()->tax_rate_override);
    }

    public function test_product_tax_breakdown_defaults_to_zero_for_untaxed_categories(): void
    {
        $category = Category::factory()->create(['tax_rate' => 0]);
        $product = Product::factory()->create(['category_id' => $category->id, 'price' => 100]);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.taxRate', 0)
            ->assertJsonPath('data.basePrice', 100)
            ->assertJsonPath('data.taxAmount', 0);
    }

    public function test_creating_a_product_persists_the_new_billing_fields(): void
    {
        $category = Category::factory()->create();
        $brand = Brand::factory()->create(['name' => 'Acme']);

        $payload = [
            'name' => 'Mobile Charger',
            'itemType' => 'GOODS',
            'price' => 1200,
            'discountedPrice' => 1100,
            'stock' => 10,
            'categoryId' => $category->id,
            'sku' => 'CHG-001',
            'itemCode' => 'IC-9',
            'hsnSacCode' => '8504',
            'brandId' => $brand->id,
            'unit' => 'PCS',
            'purchasePrice' => 900,
            'partNo' => 'PN-55',
        ];

        $response = $this->actingAsUser(User::factory()->admin()->create())
            ->postJson('/api/v1/products', $payload)
            ->assertOk();

        $response
            ->assertJsonPath('data.sku', 'CHG-001')
            ->assertJsonPath('data.itemCode', 'IC-9')
            ->assertJsonPath('data.hsnSacCode', '8504')
            ->assertJsonPath('data.brand.name', 'Acme')
            ->assertJsonPath('data.unit', 'PCS')
            ->assertJsonPath('data.purchasePrice', '900.00')
            ->assertJsonPath('data.partNo', 'PN-55');

        $this->assertDatabaseHas('products', ['sku' => 'CHG-001', 'hsn_sac_code' => '8504']);
    }

    public function test_product_sku_must_be_unique_but_can_keep_its_own_value_on_update(): void
    {
        $admin = User::factory()->admin()->create();
        $existing = Product::factory()->create(['sku' => 'DUP-1']);
        $product = Product::factory()->create(['sku' => 'DUP-1-OWN']);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/products/{$product->id}", ['sku' => 'DUP-1'])
            ->assertStatus(422);

        $this->actingAsUser($admin)
            ->patchJson("/api/v1/products/{$product->id}", ['sku' => 'DUP-1-OWN'])
            ->assertOk()
            ->assertJsonPath('data.sku', 'DUP-1-OWN');
    }

    public function test_creating_a_product_persists_tags(): void
    {
        $category = Category::factory()->create();

        $this->actingAsUser(User::factory()->admin()->create())
            ->postJson('/api/v1/products', [
                'name' => 'Combo Pack',
                'price' => 199,
                'discountedPrice' => 199,
                'stock' => 5,
                'categoryId' => $category->id,
                'tags' => ['BOGO', 'Combo'],
            ])
            ->assertOk()
            ->assertJsonPath('data.tags', ['BOGO', 'Combo']);

        $this->assertDatabaseHas('products', ['name' => 'Combo Pack']);
        $this->assertSame(['BOGO', 'Combo'], Product::where('name', 'Combo Pack')->firstOrFail()->tags);
    }

    public function test_updating_a_product_replaces_its_tags(): void
    {
        $product = Product::factory()->create(['tags' => ['BOGO']]);

        $this->actingAsUser(User::factory()->admin()->create())
            ->patchJson("/api/v1/products/{$product->id}", ['tags' => ['Festive']])
            ->assertOk()
            ->assertJsonPath('data.tags', ['Festive']);

        $this->assertSame(['Festive'], $product->fresh()->tags);
    }

    public function test_placing_an_order_sends_an_order_placed_sms(): void
    {
        config([
            'sms.enabled' => true,
            'sms.templates.order_placed.dlt_template_id' => 'dlt-order-placed',
        ]);
        Http::fake(['*' => Http::response('000', 200)]);

        $category = Category::factory()->create(['tax_rate' => 0]);
        $product = Product::factory()->create(['category_id' => $category->id, 'price' => 100]);
        $user = User::factory()->create(['phone' => '9800000077']);

        $this->actingAsUser($user)
            ->postJson('/api/v1/orders', [
                'paymentMethod' => 'COD',
                'total' => 100,
                'items' => [['productId' => $product->id, 'quantity' => 1]],
            ])
            ->assertOk();

        Http::assertSent(fn ($request) => $request['number'] === '919800000077'
            && str_contains($request['text'], 'has been placed successfully'));
    }

    public function test_order_item_snapshots_the_tax_rate_at_order_time(): void
    {
        $category = Category::factory()->create(['tax_rate' => 18]);
        $product = Product::factory()->create(['category_id' => $category->id, 'price' => 1200]);
        $user = User::factory()->create();

        $this->actingAsUser($user)
            ->postJson('/api/v1/orders', [
                'paymentMethod' => 'COD',
                'total' => 1200,
                'items' => [['productId' => $product->id, 'quantity' => 1]],
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_items', ['product_id' => $product->id, 'tax_rate' => 18]);

        // Changing the category's rate afterwards must not alter the already-placed order.
        $category->update(['tax_rate' => 28]);

        $order = Order::where('user_id', $user->id)->first();
        $this->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.items.0.basePrice', 1016.95)
            ->assertJsonPath('data.items.0.taxAmount', 183.05);

        $this->assertDatabaseHas('order_items', ['product_id' => $product->id, 'tax_rate' => 18]);
    }

    public function test_an_order_snapshots_the_products_own_tax_rate_override_not_the_categorys_rate(): void
    {
        $category = Category::factory()->create(['tax_rate' => 5]);
        $product = Product::factory()->create([
            'category_id' => $category->id, 'price' => 1180, 'tax_rate_override' => 18,
        ]);
        $user = User::factory()->create();

        $this->actingAsUser($user)
            ->postJson('/api/v1/orders', [
                'paymentMethod' => 'COD',
                'total' => 1180,
                'items' => [['productId' => $product->id, 'quantity' => 1]],
            ])
            ->assertOk();

        $this->assertDatabaseHas('order_items', ['product_id' => $product->id, 'tax_rate' => 18]);
    }
}
