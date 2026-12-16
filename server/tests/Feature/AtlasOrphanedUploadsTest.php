<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageStoreSettings;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AtlasOrphanedUploadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_it_lists_orphaned_files_but_not_files_in_use(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('orphan.png', 'x');
        Storage::disk('uploads')->put('in-use.png', 'x');

        Product::factory()->create(['images' => ['uploads/in-use.png']]);

        Livewire::test(ManageStoreSettings::class)
            ->assertSuccessful()
            ->assertSee('orphan.png')
            ->assertDontSee('in-use.png');
    }

    public function test_it_shows_an_empty_state_when_there_are_no_orphans(): void
    {
        Storage::fake('uploads');

        Livewire::test(ManageStoreSettings::class)
            ->assertSuccessful()
            ->assertSee('No orphaned files found.');
    }

    public function test_deleting_a_single_file_removes_only_that_file(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('orphan.png', 'x');
        Storage::disk('uploads')->put('other-orphan.png', 'x');

        Livewire::test(ManageStoreSettings::class)
            ->call('deleteFile', 'orphan.png');

        Storage::disk('uploads')->assertMissing('orphan.png');
        Storage::disk('uploads')->assertExists('other-orphan.png');
    }

    public function test_delete_all_removes_every_orphan_but_not_a_category_icon(): void
    {
        Storage::fake('uploads');
        Storage::disk('uploads')->put('orphan.png', 'x');
        Storage::disk('uploads')->put('other-orphan.png', 'x');
        Storage::disk('uploads')->put('icon.png', 'x');

        Category::factory()->create(['icon_url' => 'uploads/icon.png']);

        Livewire::test(ManageStoreSettings::class)
            ->call('deleteAll');

        Storage::disk('uploads')->assertMissing('orphan.png');
        Storage::disk('uploads')->assertMissing('other-orphan.png');
        Storage::disk('uploads')->assertExists('icon.png');
    }
}
