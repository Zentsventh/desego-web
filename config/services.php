<?php

$whatsappApiVersion = ltrim((string) env('WHATSAPP_API_VERSION', 'v21.0'), '/');
$whatsappPhoneId = trim((string) env('WHATSAPP_PHONE_NUMBER_ID', ''));
$whatsappDefaultEndpoint = $whatsappPhoneId !== ''
    ? "https://graph.facebook.com/{$whatsappApiVersion}/{$whatsappPhoneId}/messages"
    : "https://graph.facebook.com/{$whatsappApiVersion}/me/messages";
$whatsappEndpoint = trim((string) env('DESEGO_WHATSAPP_ENDPOINT', '')) ?: $whatsappDefaultEndpoint;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'api_key_secondary' => env('GEMINI_API_KEY_SECONDARY'),
        'model' => env('GEMINI_MODEL', 'gemini-2.5-flash'),
    ],

    'groq' => [
        'api_key' => env('GROQ_API_KEY'),
        'api_key_secondary' => env('GROQ_API_KEY_SECONDARY'),
        'model' => env('GROQ_MODEL', 'openai/gpt-oss-20b'),
    ],

    'apiperu' => [
        'token' => env('API_PERU_TOKEN'),
        'document_url' => env('API_PERU_DOCUMENT_URL', 'https://api.apis.net.pe/v2'),
    ],

    'whatsapp' => [
        'token' => env('DESEGO_WHATSAPP_TOKEN') ?: env('WHATSAPP_TOKEN'),
        'phone_number_id' => $whatsappPhoneId !== '' ? $whatsappPhoneId : null,
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'api_version' => $whatsappApiVersion,
        'endpoint' => $whatsappEndpoint,
        'verification_endpoint' => trim((string) env('DESEGO_WHATSAPP_VERIFICATION_ENDPOINT', '')) ?: $whatsappEndpoint,
        'webhook_secret' => env('WHATSAPP_WEBHOOK_SECRET') ?: env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'require_reservation_otp' => (bool) env('DESEGO_REQUIRE_RESERVATION_OTP', false),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_REDIRECT_URI', 'http://localhost:8000/auth/google/callback'),
    ],

    'google_maps' => [
        'browser_key' => env('GOOGLE_MAPS_BROWSER_KEY'),
    ],

    'niubiz' => [
        'user' => env('NIUBIZ_USER'),
        'password' => env('NIUBIZ_PASSWORD'),
        'merchant_id' => env('NIUBIZ_MERCHANT_ID'),
        'env' => env('NIUBIZ_ENV', 'sandbox'),
    ],

    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        'voice_id' => env('ELEVENLABS_VOICE_ID', 'JBFqnCBsd6RMkjVDRZzb'),
        'model_id' => env('ELEVENLABS_MODEL_ID', 'eleven_multilingual_v2'),
    ],

];
