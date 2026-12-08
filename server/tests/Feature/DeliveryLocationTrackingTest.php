<?php

namespace Tests\Feature;

use App\Models\DeliveryAssignment;
use App\Models\DeliveryPartner;
use App\Models\Order;
use App\Models\StoreSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeliveryLocationTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_partner_can_update_location_while_out_for_delivery(): void
    {
        $partner = DeliveryPartner::factory()->create();
        $order = Order::factory()->create();
        $assignment = DeliveryAssignment::create([
            'order_id' => $order->id,
            'delivery_partner_id' => $partner->id,
            'status' => 'OUT_FOR_DELIVERY',
        ]);

        $this->actingAsPartner($partner)
            ->postJson("/api/v1/partner/orders/{$order->id}/location", ['latitude' => 22.5726, 'longitude' => 88.3639])
            ->assertOk();

        $assignment->refresh();
        $this->assertSame('22.5726000', $assignment->current_lat);
        $this->assertSame('88.3639000', $assignment->current_lng);
        $this->assertNotNull($assignment->location_updated_at);
    }

    public function test_partner_cannot_update_location_before_being_out_for_delivery(): void
    {
        $partner = DeliveryPartner::factory()->create();
        $order = Order::factory()->create();
        DeliveryAssignment::create(['order_id' => $order->id, 'delivery_partner_id' => $partner->id, 'status' => 'ASSIGNED']);

        $this->actingAsPartner($partner)
            ->postJson("/api/v1/partner/orders/{$order->id}/location", ['latitude' => 22.5726, 'longitude' => 88.3639])
            ->assertStatus(400);
    }

    public function test_partner_cannot_update_location_for_an_order_not_theirs(): void
    {
        $partner = DeliveryPartner::factory()->create();
        $other = DeliveryPartner::factory()->create();
        $order = Order::factory()->create();
        DeliveryAssignment::create(['order_id' => $order->id, 'delivery_partner_id' => $other->id, 'status' => 'OUT_FOR_DELIVERY']);

        $this->actingAsPartner($partner)
            ->postJson("/api/v1/partner/orders/{$order->id}/location", ['latitude' => 22.5726, 'longitude' => 88.3639])
            ->assertStatus(404);
    }

    public function test_tracking_is_disabled_when_the_store_setting_is_off_even_with_a_location_on_record(): void
    {
        StoreSetting::current()->update(['live_tracking_enabled' => false]);

        $user = User::factory()->create();
        $partner = DeliveryPartner::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        DeliveryAssignment::create([
            'order_id' => $order->id,
            'delivery_partner_id' => $partner->id,
            'status' => 'OUT_FOR_DELIVERY',
            'current_lat' => 22.5726,
            'current_lng' => 88.3639,
            'location_updated_at' => now(),
        ]);

        $this->actingAsUser($user)
            ->getJson("/api/v1/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.trackingEnabled', false)
            ->assertJsonPath('data.latitude', null)
            ->assertJsonPath('data.longitude', null);
    }

    public function test_tracking_returns_coordinates_when_enabled_and_out_for_delivery(): void
    {
        StoreSetting::current()->update(['live_tracking_enabled' => true]);

        $user = User::factory()->create();
        $partner = DeliveryPartner::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        DeliveryAssignment::create([
            'order_id' => $order->id,
            'delivery_partner_id' => $partner->id,
            'status' => 'OUT_FOR_DELIVERY',
            'current_lat' => 22.5726,
            'current_lng' => 88.3639,
            'location_updated_at' => now(),
        ]);

        $this->actingAsUser($user)
            ->getJson("/api/v1/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.trackingEnabled', true)
            ->assertJsonPath('data.latitude', 22.5726)
            ->assertJsonPath('data.longitude', 88.3639);
    }

    public function test_tracking_is_disabled_once_delivered_even_with_the_setting_on(): void
    {
        StoreSetting::current()->update(['live_tracking_enabled' => true]);

        $user = User::factory()->create();
        $partner = DeliveryPartner::factory()->create();
        $order = Order::factory()->create(['user_id' => $user->id]);
        DeliveryAssignment::create([
            'order_id' => $order->id,
            'delivery_partner_id' => $partner->id,
            'status' => 'DELIVERED',
            'current_lat' => 22.5726,
            'current_lng' => 88.3639,
            'location_updated_at' => now(),
        ]);

        $this->actingAsUser($user)
            ->getJson("/api/v1/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data.trackingEnabled', false);
    }

    public function test_tracking_reports_not_found_for_another_users_order(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $order = Order::factory()->create(['user_id' => $owner->id]);

        $this->actingAsUser($user)
            ->getJson("/api/v1/orders/{$order->id}/tracking")
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('message', 'Order not found');
    }
}
