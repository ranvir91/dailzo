<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_an_address_with_a_location_stores_latitude_and_longitude(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsUser($user)->postJson('/api/v1/addresses', [
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
            'latitude' => 22.5726,
            'longitude' => 88.3639,
        ])->assertOk();

        $response->assertJsonPath('data.latitude', 22.5726)
            ->assertJsonPath('data.longitude', 88.3639);

        $address = Address::where('user_id', $user->id)->firstOrFail();
        $this->assertEqualsWithDelta(22.5726, $address->latitude, 0.0001);
        $this->assertEqualsWithDelta(88.3639, $address->longitude, 0.0001);
    }

    public function test_an_address_can_be_created_without_a_location(): void
    {
        $user = User::factory()->create();

        $this->actingAsUser($user)->postJson('/api/v1/addresses', [
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
        ])->assertOk()
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);
    }

    public function test_updating_an_address_can_set_its_location(): void
    {
        $user = User::factory()->create();
        $address = $user->addresses()->create([
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
        ]);

        $this->actingAsUser($user)->putJson("/api/v1/addresses/{$address->id}", [
            'latitude' => 12.9716,
            'longitude' => 77.5946,
        ])->assertOk()
            ->assertJsonPath('data.latitude', 12.9716)
            ->assertJsonPath('data.longitude', 77.5946);
    }

    public function test_a_latitude_out_of_range_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAsUser($user)->postJson('/api/v1/addresses', [
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
            'latitude' => 999,
            'longitude' => 88.3639,
        ])->assertStatus(422);
    }

    public function test_creating_an_address_with_a_maps_link_stores_it(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAsUser($user)->postJson('/api/v1/addresses', [
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
            'latitude' => 22.5726,
            'longitude' => 88.3639,
            'mapsLink' => 'https://maps.google.com/maps?q=22.5726,88.3639',
        ])->assertOk();

        $response->assertJsonPath('data.mapsLink', 'https://maps.google.com/maps?q=22.5726,88.3639');

        $address = Address::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('https://maps.google.com/maps?q=22.5726,88.3639', $address->maps_link);
    }

    public function test_updating_an_address_can_set_its_maps_link(): void
    {
        $user = User::factory()->create();
        $address = $user->addresses()->create([
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
        ]);

        $this->actingAsUser($user)->putJson("/api/v1/addresses/{$address->id}", [
            'mapsLink' => 'https://maps.app.goo.gl/abc123',
        ])->assertOk()
            ->assertJsonPath('data.mapsLink', 'https://maps.app.goo.gl/abc123');
    }

    public function test_address_response_does_not_include_timestamps(): void
    {
        $user = User::factory()->create();
        $user->addresses()->create([
            'label' => 'Home',
            'line1' => '221B Baker Street',
            'city' => 'Kolkata',
            'pincode' => '700001',
        ]);

        $this->actingAsUser($user)->getJson('/api/v1/addresses')
            ->assertOk()
            ->assertJsonMissingPath('data.0.createdAt')
            ->assertJsonMissingPath('data.0.updatedAt')
            ->assertJsonMissingPath('data.0.deletedAt');
    }
}
