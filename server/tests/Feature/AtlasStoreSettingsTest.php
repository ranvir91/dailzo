<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageStoreSettings;
use App\Models\StoreSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
