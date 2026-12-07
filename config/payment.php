<?php

return [

    /*
    |--------------------------------------------------------------------------
    | درگاه پرداخت پیش‌فرض
    |--------------------------------------------------------------------------
    |
    | مقدار: zarinpal | idpay | melli
    | برای افزودن درگاه جدید: کلاس را در gateways ثبت و این مقدار را تغییر دهید.
    |
    */
    'default' => env('PAYMENT_GATEWAY', 'zarinpal'),

    /*
    |--------------------------------------------------------------------------
    | درگاه‌های موجود
    |--------------------------------------------------------------------------
    |
    | هر درگاه باید PaymentGatewayInterface را پیاده‌سازی کند.
    |
    */
    'gateways' => [
        'zarinpal' => \App\Services\Payment\ZarinpalGateway::class,
        'idpay' => \App\Services\Payment\IdpayGateway::class,
        'melli' => \App\Services\Payment\MelliGateway::class,
    ],

];
