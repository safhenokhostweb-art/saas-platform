<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'hcaptcha' => [
        'sitekey' => env('HCAPTCHA_SITEKEY', ''),
        'secret' => env('HCAPTCHA_SECRET', ''),
        'skip_in_local' => filter_var(env('AUTH_CAPTCHA_SKIP_IN_LOCAL', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'zarinpal' => [
        'merchant_id' => env('ZARINPAL_MERCHANT_ID', ''),
        'sandbox' => filter_var(env('ZARINPAL_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'idpay' => [
        'api_key' => env('IDPAY_API_KEY', ''),
        'sandbox' => filter_var(env('IDPAY_SANDBOX', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'melli' => [
        'merchant_id' => env('MELLI_MERCHANT_ID', ''),
        'terminal_id' => env('MELLI_TERMINAL_ID', ''),
        'transaction_key' => env('MELLI_TRANSACTION_KEY', ''),
        'sandbox' => filter_var(env('MELLI_SANDBOX', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    | آدرس دامنهٔ اصلی برای callback بانک (مثلاً https://safhenokhost.ir).
    | اگر تنظیم شود، بانک کاربر را به این آدرس برمی‌گرداند و سایت مالک
    | آن را به پنل فوروارد می‌کند. برای حفظ لینک بانک روی دامنهٔ اصلی.
    */
    'payment_callback_url' => env('PAYMENT_CALLBACK_URL', null),

    /*
    | تعداد روز پشتیبانی رایگان برای مشتریان جدید (خرید لایسنس قالب سایت).
    | در این مدت مشتری می‌تواند ماژول‌ها را بروزرسانی کند. مقدار پیش‌فرض: ۳۰ روز.
    */
    'free_support_days_for_new_license' => (int) env('FREE_SUPPORT_DAYS_FOR_NEW_LICENSE', 30),

    /*
    |--------------------------------------------------------------------------
    | DeepSeek API
    |--------------------------------------------------------------------------
    |
    | استفاده‌شده توسط Agent Layer و DeepSeekClient
    |
    */

    // Theme Builder & Platform AI — GapGPT Exclusive (OpenAI-compatible)
    'theme_ai' => [
        'provider'  => 'gapgpt',
        'model'     => env('GAPGPT_MODEL', env('THEME_AI_MODEL', 'gpt-4o-mini')),
    ],

    'gapgpt' => [
        'key'       => env('GAPGPT_API_KEY', ''),
        'base_url'  => env('GAPGPT_BASE_URL', 'https://api.gapgpt.app/v1'),
    ],

    // 8.3d: Slack webhook alerting for critical anomalies + deployment events
    'slack_alert' => [
        'webhook' => env('SLACK_ALERT_WEBHOOK'),
        'channel' => env('SLACK_ALERT_CHANNEL', '#alerts'),
    ],

    // 8.4d: OpenTelemetry OTLP export to Jaeger/Tempo
    // Set OTEL_EXPORTER_OTLP_ENDPOINT=http://jaeger:4318 to enable
    'otel' => [
        'endpoint' => env('OTEL_EXPORTER_OTLP_ENDPOINT'),
    ],

    'customer_provision_secret' => env('CUSTOMER_PROVISION_SECRET', ''),

    // TB-AI Studio — local developer tool import pipeline
    'studio' => [
        'api_key' => env('STUDIO_API_KEY', ''),
        'secret'  => env('STUDIO_SECRET', ''),
    ],

    // Customer-site default DB credentials — auto-filled on new site creation
    'customer_db' => [
        'host'     => env('CUSTOMER_DB_HOST', '127.0.0.1'),
        'user'     => env('CUSTOMER_DB_USER', ''),
        'password' => env('CUSTOMER_DB_PASSWORD', ''),
        'name'     => env('CUSTOMER_DB_NAME', 'customer_site'),
    ],

    // ArvanCloud DNS API (panel setting takes precedence; .env fallback supported)
    'arvancloud' => [
        'api_key'     => env('ARVANCLOUD_API_KEY', env('ARVAN_API_KEY', '')),
        'base_url'    => env('ARVANCLOUD_API_BASE_URL', 'https://napi.arvancloud.ir/cdn/4.0/domains'),
        'root_domain' => env('ARVANCLOUD_ROOT_DOMAIN', ''),
    ],

    // Deployment-System Hub Server Disk Guard (HMAC signed API)
    'deployment_disk_agent' => [
        'url'    => env('SERVER_DISK_AGENT_URL', ''),
        'secret' => env('SERVER_DISK_AGENT_SECRET', ''),
    ],

];
