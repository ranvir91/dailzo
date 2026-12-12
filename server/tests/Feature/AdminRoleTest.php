<?php

namespace Tests\Feature;

use App\Filament\Resources\AcquisitionGoodieResource;
use App\Filament\Resources\AdminResource;
use App\Filament\Resources\AdminResource\Pages\ListAdmins;
use App\Filament\Resources\CategoryResource;
use App\Filament\Resources\DeliveryPartnerResource;
use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductResource;
use App\Filament\Resources\ServicePincodeResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\VendorResource;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Covers the SUPERADMIN/STAFF split: a STAFF account is scoped to Catalog +
 * Orders in Atlas (see AdminResource, ManageStoreSettings, and every
 * VisibleToSuperAdminOnly resource) — everything else (Store settings,
 * Admin management, Vendors, Delivery partners, Acquisition goodies,
 * Serviceable pincodes) stays SUPERADMIN-only.
 */
class AdminRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_superadmin_can_access_the_atlas_panel(): void
    {
        $this->assertTrue(
            User::factory()->admin()->create()->canAccessPanel(Filament::getPanel('admin'))
        );
    }

    public function test_staff_can_access_the_atlas_panel(): void
    {
        $this->assertTrue(
            User::factory()->staff()->create()->canAccessPanel(Filament::getPanel('admin'))
        );
    }

    public function test_a_customer_cannot_access_the_atlas_panel(): void
    {
        $this->assertFalse(
            User::factory()->create(['role' => 'CUSTOMER'])->canAccessPanel(Filament::getPanel('admin'))
        );
    }

    public function test_a_deactivated_admin_cannot_access_the_atlas_panel(): void
    {
        $this->assertFalse(
            User::factory()->admin()->inactive()->create()->canAccessPanel(Filament::getPanel('admin'))
        );
        $this->assertFalse(
            User::factory()->staff()->inactive()->create()->canAccessPanel(Filament::getPanel('admin'))
        );
    }

    public function test_staff_cannot_see_superadmin_only_resources(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->assertFalse(UserResource::canViewAny());
        $this->assertFalse(VendorResource::canViewAny());
        $this->assertFalse(DeliveryPartnerResource::canViewAny());
        $this->assertFalse(AcquisitionGoodieResource::canViewAny());
        $this->assertFalse(ServicePincodeResource::canViewAny());
        $this->assertFalse(AdminResource::canViewAny());
    }

    public function test_superadmin_can_see_every_resource(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->assertTrue(UserResource::canViewAny());
        $this->assertTrue(VendorResource::canViewAny());
        $this->assertTrue(DeliveryPartnerResource::canViewAny());
        $this->assertTrue(AcquisitionGoodieResource::canViewAny());
        $this->assertTrue(ServicePincodeResource::canViewAny());
        $this->assertTrue(AdminResource::canViewAny());
    }

    public function test_staff_can_see_catalog_and_orders_resources(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->assertTrue(ProductResource::canViewAny());
        $this->assertTrue(CategoryResource::canViewAny());
        $this->assertTrue(OrderResource::canViewAny());
    }

    public function test_staff_hitting_the_admin_resource_url_directly_gets_forbidden(): void
    {
        $this->actingAs(User::factory()->staff()->create());

        $this->get(AdminResource::getUrl())->assertForbidden();
    }

    public function test_superadmin_can_create_a_staff_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(AdminResource\Pages\CreateAdmin::class)
            ->fillForm([
                'name' => 'New Staffer',
                'phone' => '9123456780',
                'email' => 'staffer@example.com',
                'role' => 'STAFF',
                'is_active' => true,
                'password' => 'secret123',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::where('phone', '9123456780')->first();
        $this->assertNotNull($created);
        $this->assertSame('STAFF', $created->role);
        $this->assertTrue($created->is_active);
    }

    public function test_admin_resource_only_lists_admin_tier_accounts(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $staff = User::factory()->staff()->create();
        $customer = User::factory()->create(['role' => 'CUSTOMER']);

        $this->actingAs($superAdmin);

        Livewire::test(ListAdmins::class)
            ->assertCanSeeTableRecords([$superAdmin, $staff])
            ->assertCanNotSeeTableRecords([$customer]);
    }

    public function test_deactivating_an_admin_blocks_their_atlas_access(): void
    {
        $staff = User::factory()->staff()->create();
        $superAdmin = User::factory()->admin()->create();

        $this->actingAs($superAdmin);

        Livewire::test(AdminResource\Pages\EditAdmin::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($staff->fresh()->is_active);
        $this->assertFalse($staff->fresh()->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_the_delete_action_is_hidden_for_your_own_admin_row(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $otherStaff = User::factory()->staff()->create();

        $this->actingAs($superAdmin);

        Livewire::test(ListAdmins::class)
            ->assertTableActionHidden('delete', $superAdmin)
            ->assertTableActionVisible('delete', $otherStaff);
    }
}
