<?php

namespace Tests\Feature;

use App\Filament\Pages\ManageStoreSettings;
use App\Models\StoreSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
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

    public function test_a_notice_message_can_be_enabled_from_atlas(): void
    {
        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['notice_enabled' => true, 'notice_message' => 'Delivery closed on 26th Dec.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $settings = StoreSetting::current();
        $this->assertTrue($settings->notice_enabled);
        $this->assertSame('Delivery closed on 26th Dec.', $settings->notice_message);
    }

    public function test_a_notice_message_is_required_once_enabled(): void
    {
        Livewire::test(ManageStoreSettings::class)
            ->fillForm(['notice_enabled' => true, 'notice_message' => ''])
            ->call('save')
            ->assertHasFormErrors(['notice_message']);
    }

    public function test_the_sms_balance_is_only_fetched_on_demand_and_then_displayed(): void
    {
        config(['sms.balance_url' => 'https://gateway.example.test/GetBalance', 'sms.api_key' => 'test-key']);
        Http::fake(['gateway.example.test/*' => Http::response([
            'ErrorCode' => '0',
            'ErrorMessage' => 'Success',
            'Balance' => 'INR : 5394.7500',
        ], 200)]);

        $component = Livewire::test(ManageStoreSettings::class);
        Http::assertNothingSent();

        $component->call('checkSmsBalance');
        Http::assertSentCount(1);
        $this->assertSame('INR : 5394.7500', $component->get('smsBalance')['balance']);
    }
}
