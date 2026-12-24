<?php

return [

    // Kill switch — off by default so local/dev/test never burns real SMS
    // credits. When false, SmsService logs what it would have sent instead
    // of calling the gateway, and still returns true (callers don't need to
    // branch on this).
    'enabled' => (bool) env('SMS_ENABLED', false),

    // --- SMS Gateway Hub (smsgatewayhub.com) "SendSMS" API ---
    'gateway_url' => env('SMS_GATEWAY_URL', 'https://www.smsgatewayhub.com/api/mt/SendSMS'),

    // "GetBalance" API — read-only, costs no credits, so unlike 'enabled'
    // above there's no kill switch gating it (see SmsService::checkBalance).
    'balance_url' => env('SMS_BALANCE_URL', 'https://www.smsgatewayhub.com/api/mt/GetBalance'),

    'api_key' => env('SMS_API_KEY'),
    'sender_id' => env('SMS_SENDER_ID'),
    'route' => env('SMS_ROUTE', '47'),
    'entity_id' => env('SMS_ENTITY_ID'),
    'channel' => env('SMS_CHANNEL', '2'),
    'dcs' => env('SMS_DCS', '0'),
    'flash_sms' => env('SMS_FLASH_SMS', '0'),

    /**
     * One entry per SMS use case — this is the single place to edit wording.
     *
     * `text` must stay an exact character-for-character match of what's
     * approved/registered against `dlt_template_id` on your DLT entity, or
     * the gateway will reject the send (Indian TRAI/DLT regulation) — so
     * editing the wording here almost always means re-registering the
     * template with your DLT operator first and updating the id in .env.
     *
     * `{placeholders}` are substituted by SmsService::send()'s $params.
     * `dlt_template_id` is per-template and account-specific, so it's kept
     * in .env rather than hardcoded here.
     */
    'templates' => [

        'otp' => [
            'text' => 'Your Dailzu login OTP is {otp}. Valid for {minutes} minutes. Do not share it with anyone. Team Dailzu',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_OTP'),
        ],

        'order_placed' => [
            'text' => 'Order confirmed! Your Dailzu order #{orderId} for Rs. 999 has been placed. We\'ll notify you with delivery updates soon.',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ORDER_PLACED'),
        ],

        'order_out_for_delivery' => [
            // 'text' => 'Your Dailzu order #{orderId} is out for delivery. Share OTP {otp} with the delivery partner to confirm receipt.',
            'text' => 'Your Dailzu order #{orderId} is out for delivery! Our delivery partner will reach you soon. Track order: https://dailzu.com/track \nTeam Dailzu',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ORDER_OUT_FOR_DELIVERY'),
        ],

        'order_delivered' => [
            'text' => 'Your Dailzu order #{orderId} has been delivered. Thank you for shopping with Dailzu!',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ORDER_DELIVERED'),
        ],

        'acquisition_milestone_unlocked' => [
            'text' => 'Great news! Your surprise reward for milestone {milestone} is ready. Open the Dailzu app to reveal it.',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ACQUISITION_MILESTONE_UNLOCKED'),
        ],

        'acquisition_coupon_issued' => [
            'text' => 'Congratulations! You have earned a Rs.{amount} reward. Use code {code} on your next Dailzu order.',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ACQUISITION_COUPON_ISSUED'),
        ],

        'acquisition_order2_reminder' => [
            'text' => 'Your next Dailzu order unlocks a surprise gift! Order now to claim it before the offer ends.',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ACQUISITION_ORDER2_REMINDER'),
        ],

        'acquisition_order3_reminder' => [
            'text' => 'Last chance! Place one more Dailzu order now to unlock your final reward.',
            'dlt_template_id' => env('SMS_DLT_TEMPLATE_ACQUISITION_ORDER3_REMINDER'),
        ],

    ],

];
