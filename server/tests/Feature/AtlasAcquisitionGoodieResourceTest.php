<?php

namespace Tests\Feature;

use App\Filament\Resources\AcquisitionGoodieResource\Pages\ListAcquisitionGoodies;
use App\Models\AcquisitionGoodie;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AtlasAcquisitionGoodieResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_an_admin_can_create_a_goodie_for_a_slot(): void
    {
        Livewire::test(\App\Filament\Resources\AcquisitionGoodieResource\Pages\CreateAcquisitionGoodie::class)
            ->fillForm([
                'milestone_order_number' => 1,
                'name' => 'Insulated Lunch Bag',
                'description' => 'Keeps groceries cold on the way home.',
                'is_active' => true,
                'sort_order' => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('acquisition_goodies', [
            'milestone_order_number' => 1,
            'name' => 'Insulated Lunch Bag',
            'is_active' => true,
        ]);
    }

    public function test_the_table_can_be_filtered_by_slot(): void
    {
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 1, 'name' => 'Water Bottle']);
        AcquisitionGoodie::factory()->create(['milestone_order_number' => 2, 'name' => 'Coffee Mug']);

        Livewire::test(ListAcquisitionGoodies::class)
            ->assertCanSeeTableRecords(AcquisitionGoodie::all())
            ->filterTable('milestone_order_number', 1)
            ->assertCanSeeTableRecords(AcquisitionGoodie::where('milestone_order_number', 1)->get())
            ->assertCanNotSeeTableRecords(AcquisitionGoodie::where('milestone_order_number', 2)->get());
    }

    public function test_an_inactive_goodie_can_be_reactivated_from_the_table(): void
    {
        $goodie = AcquisitionGoodie::factory()->create(['is_active' => false]);

        Livewire::test(ListAcquisitionGoodies::class)
            ->assertTableColumnStateSet('is_active', false, record: $goodie);
    }
}
