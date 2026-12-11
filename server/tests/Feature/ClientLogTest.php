<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_mobile_crash_report_is_written_to_the_mobile_channel(): void
    {
        $path = storage_path('logs/mobile-test.log');
        @unlink($path);
        config(['logging.channels.mobile.path' => $path]);

        $this->postJson('/api/v1/logs/mobile', [
            'message' => 'Null check operator used on a null value',
            'stack' => '#0 package:dailzo_mobile/main.dart',
            'app_version' => '1.2.3',
        ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertFileExists($path);
        $this->assertStringContainsString('Null check operator used on a null value', file_get_contents($path));

        @unlink($path);
    }

    public function test_a_delivery_app_crash_report_is_written_to_the_delivery_channel_not_mobile(): void
    {
        $mobilePath = storage_path('logs/mobile-test.log');
        $deliveryPath = storage_path('logs/delivery-test.log');
        @unlink($mobilePath);
        @unlink($deliveryPath);
        config([
            'logging.channels.mobile.path' => $mobilePath,
            'logging.channels.delivery.path' => $deliveryPath,
        ]);

        $this->postJson('/api/v1/logs/delivery', [
            'message' => 'Failed to update order status',
        ])->assertOk();

        $this->assertFileExists($deliveryPath);
        $this->assertFileDoesNotExist($mobilePath);

        @unlink($deliveryPath);
    }

    public function test_message_is_required(): void
    {
        $this->postJson('/api/v1/logs/mobile', [])
            ->assertStatus(422)
            ->assertJson(['success' => false]);
    }

    public function test_a_warning_level_report_is_logged_as_a_warning_not_an_error(): void
    {
        $path = storage_path('logs/mobile-test.log');
        @unlink($path);
        config(['logging.channels.mobile.path' => $path]);

        $this->postJson('/api/v1/logs/mobile', [
            'message' => 'deprecated_member_use: foo is deprecated',
            'level' => 'warning',
        ])->assertOk();

        $contents = file_get_contents($path);
        $this->assertStringContainsString('.WARNING:', $contents);
        $this->assertStringNotContainsString('.ERROR:', $contents);

        @unlink($path);
    }

    public function test_an_invalid_level_is_rejected(): void
    {
        $this->postJson('/api/v1/logs/mobile', [
            'message' => 'something happened',
            'level' => 'critical',
        ])->assertStatus(422);
    }
}
