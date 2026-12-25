<?php

namespace Tests\Feature;

use App\Models\StoreSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The mobile app's checkout screen renders its payment method options from
 * this endpoint (see ApiService.fetchStoreSettings) instead of a hardcoded
 * list, so whatever's configured in Atlas > Settings > App & operations
 * takes effect without an app update — this locks in that contract.
 */
class StoreSettingsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_store_settings_endpoint_returns_the_configured_payment_methods(): void
    {
        $this->getJson('/api/v1/settings/store')
            ->assertOk()
            ->assertJsonPath('data.paymentMethods', ['COD', 'UPI', 'Cards']);
    }

    public function test_changing_payment_methods_in_atlas_is_reflected_on_the_public_endpoint(): void
    {
        StoreSetting::current()->update(['payment_methods' => ['COD', 'Wallet']]);

        $this->getJson('/api/v1/settings/store')
            ->assertOk()
            ->assertJsonPath('data.paymentMethods', ['COD', 'Wallet']);
    }

    public function test_the_notice_is_off_by_default(): void
    {
        $this->getJson('/api/v1/settings/store')
            ->assertOk()
            ->assertJsonPath('data.noticeEnabled', false);
    }

    public function test_an_atlas_configured_notice_is_reflected_on_the_public_endpoint(): void
    {
        StoreSetting::current()->update([
            'notice_enabled' => true,
            'notice_message' => 'Delivery closed on 26th Dec.',
        ]);

        $this->getJson('/api/v1/settings/store')
            ->assertOk()
            ->assertJsonPath('data.noticeEnabled', true)
            ->assertJsonPath('data.noticeMessage', 'Delivery closed on 26th Dec.');
    }
}
