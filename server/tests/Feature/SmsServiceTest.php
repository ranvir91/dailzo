<?php

namespace Tests\Feature;

use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SmsServiceTest extends TestCase
{
    use RefreshDatabase;

    private function enableSms(): void
    {
        config([
            'sms.enabled' => true,
            'sms.gateway_url' => 'https://gateway.example.test/SendSMS',
            'sms.api_key' => 'test-api-key',
            'sms.sender_id' => 'TESTIN',
            'sms.route' => '47',
            'sms.entity_id' => 'test-entity',
            'sms.templates.order_placed.dlt_template_id' => 'dlt-order-placed',
        ]);
    }

    public function test_it_does_not_call_the_gateway_when_disabled(): void
    {
        config(['sms.enabled' => false]);
        Http::fake();

        $sent = app(SmsService::class)->send('9818663272', 'order_placed', ['orderId' => 1, 'total' => '199.00']);

        $this->assertTrue($sent);
        Http::assertNothingSent();
    }

    public function test_it_renders_the_template_and_calls_the_gateway_with_expected_params(): void
    {
        $this->enableSms();
        Http::fake(['gateway.example.test/*' => Http::response('000|Success', 200)]);

        $sent = app(SmsService::class)->send('9818663272', 'order_placed', [
            'orderId' => 42,
            'total' => '1,229.00',
        ]);

        $this->assertTrue($sent);
        Http::assertSent(function ($request) {
            return str_starts_with($request->url(), 'https://gateway.example.test/SendSMS?')
                && $request['APIKey'] === 'test-api-key'
                && $request['senderid'] === 'TESTIN'
                && $request['channel'] === '2'
                && $request['DCS'] === '0'
                && $request['flashsms'] === '0'
                && $request['number'] === '919818663272'
                && $request['text'] === "Order confirmed! Your Dailzu order #42 for Rs. 999 has been placed. We'll notify you with delivery updates soon."
                && $request['route'] === '47'
                && $request['EntityId'] === 'test-entity'
                && $request['dlttemplateid'] === 'dlt-order-placed';
        });
    }

    public function test_it_normalizes_a_plain_10_digit_number_to_the_91_prefixed_format(): void
    {
        $this->enableSms();
        Http::fake(['gateway.example.test/*' => Http::response('000', 200)]);

        app(SmsService::class)->send('9818663272', 'order_placed', ['orderId' => 1, 'total' => '1']);

        Http::assertSent(fn ($request) => $request['number'] === '919818663272');
    }

    public function test_it_returns_false_for_an_unrecognizable_phone_number(): void
    {
        $this->enableSms();
        Http::fake();

        $sent = app(SmsService::class)->send('123', 'order_placed', ['orderId' => 1, 'total' => '1']);

        $this->assertFalse($sent);
        Http::assertNothingSent();
    }

    public function test_it_returns_false_when_the_gateway_request_fails(): void
    {
        $this->enableSms();
        Http::fake(['gateway.example.test/*' => Http::response('error', 500)]);

        $sent = app(SmsService::class)->send('9818663272', 'order_placed', ['orderId' => 1, 'total' => '1']);

        $this->assertFalse($sent);
    }

    public function test_it_returns_false_for_an_unconfigured_template(): void
    {
        $this->enableSms();
        Http::fake();

        $sent = app(SmsService::class)->send('9818663272', 'not_a_real_template', []);

        $this->assertFalse($sent);
        Http::assertNothingSent();
    }

    public function test_check_balance_calls_the_gateway_even_when_sms_is_disabled(): void
    {
        config([
            'sms.enabled' => false,
            'sms.balance_url' => 'https://gateway.example.test/GetBalance',
            'sms.api_key' => 'test-api-key',
        ]);
        Http::fake(['gateway.example.test/*' => Http::response([
            'ErrorCode' => '0',
            'ErrorMessage' => 'Success',
            'Balance' => 'INR : 5394.7500',
        ], 200)]);

        $result = app(SmsService::class)->checkBalance();

        $this->assertSame(['ok' => true, 'balance' => 'INR : 5394.7500', 'message' => null], $result);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://gateway.example.test/GetBalance?')
            && $request['APIKey'] === 'test-api-key');
    }

    public function test_check_balance_reports_the_gateways_own_error_message(): void
    {
        config(['sms.balance_url' => 'https://gateway.example.test/GetBalance', 'sms.api_key' => 'bad-key']);
        Http::fake(['gateway.example.test/*' => Http::response([
            'ErrorCode' => '1',
            'ErrorMessage' => 'Invalid APIKey',
        ], 200)]);

        $result = app(SmsService::class)->checkBalance();

        $this->assertSame(['ok' => false, 'balance' => null, 'message' => 'Invalid APIKey'], $result);
    }

    public function test_check_balance_handles_a_failed_request_gracefully(): void
    {
        config(['sms.balance_url' => 'https://gateway.example.test/GetBalance', 'sms.api_key' => 'test-api-key']);
        Http::fake(['gateway.example.test/*' => Http::response('Internal Server Error', 500)]);

        $result = app(SmsService::class)->checkBalance();

        $this->assertFalse($result['ok']);
        $this->assertNull($result['balance']);
    }
}
