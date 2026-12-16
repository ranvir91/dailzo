<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageStoreSettings;
use App\Models\StoreSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AtlasStoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_max_product_images_defaults_to_four(): void
    {
        $this->assertSame(4, StoreSetting::current()->max_product_images);
    }

    public function test_a_staff_admin_cannot_access_store_settings(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->assertFalse(ManageStoreSettings::canAccess());
        $this->get(ManageStoreSettings::getUrl())->assertForbidden();
    }

    public function test_max_product_images_can_be_changed_from_atlas(): void
    {
        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['max_product_images' => 2])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(2, StoreSetting::current()->max_product_images);
    }

    public function test_max_product_images_must_be_at_least_one(): void
    {
        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['max_product_images' => 0])
            ->call('save')
            ->assertHasFormErrors(['max_product_images']);
    }

    public function test_payment_qr_code_can_be_uploaded_from_atlas(): void
    {
        Storage::fake('web');

        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['payment_qr_code' => UploadedFile::fake()->image('qr.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotNull(StoreSetting::current()->payment_qr_code);
        Storage::disk('web')->assertExists(StoreSetting::current()->payment_qr_code);
    }

    public function test_invoice_signature_can_be_uploaded_from_atlas(): void
    {
        Storage::fake('web');

        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['invoice_signature' => UploadedFile::fake()->image('signature.png')])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotNull(StoreSetting::current()->invoice_signature);
        Storage::disk('web')->assertExists(StoreSetting::current()->invoice_signature);
    }
}
