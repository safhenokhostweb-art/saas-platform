<?php

namespace App\Services\Payment;

use Illuminate\Http\Request;

/**
 * استخراج یکنواخت پارامترهای بازگشت (Callback) برای همه درگاه‌های پشتیبانی‌شده.
 */
class PaymentCallbackParser
{
    /**
     * @return array{ok: bool, cancelled: bool, authority: ?string, order_id: ?string, error: ?string}
     */
    public static function parse(Request $request, string $gatewayName): array
    {
        return match ($gatewayName) {
            'idpay' => self::parseIdpay($request),
            'melli' => self::parseMelli($request),
            default => self::parseZarinpal($request),
        };
    }

    private static function parseIdpay(Request $request): array
    {
        $status = $request->input('status');
        $authority = $request->input('id');
        $orderId = $request->input('order_id');

        $ok = (int) $status === 100 && !empty($authority);

        return [
            'ok' => $ok,
            'cancelled' => !$ok,
            'authority' => $authority !== null ? (string) $authority : null,
            'order_id' => $orderId !== null ? (string) $orderId : null,
            'error' => $ok ? null : 'پرداخت لغو یا ناموفق بود.',
        ];
    }

    private static function parseMelli(Request $request): array
    {
        $resCode = $request->input('ResCode') ?? $request->input('resCode');
        $token = $request->input('Token') ?? $request->input('token');
        $orderId = $request->input('OrderId') ?? $request->input('orderId') ?? $request->input('order_id');

        $ok = $resCode !== null && (string) $resCode === '0' && !empty($token);

        return [
            'ok' => $ok,
            'cancelled' => !$ok,
            'authority' => $token !== null ? (string) $token : null,
            'order_id' => $orderId !== null ? (string) $orderId : null,
            'error' => $ok ? null : 'پرداخت در درگاه بانک ملی لغو یا ناموفق بود.',
        ];
    }

    private static function parseZarinpal(Request $request): array
    {
        $authority = $request->input('Authority');
        $status = $request->input('Status');

        $ok = strtoupper((string) $status) === 'OK' && !empty($authority);

        return [
            'ok' => $ok,
            'cancelled' => !$ok,
            'authority' => $authority !== null ? (string) $authority : null,
            'order_id' => null,
            'error' => $ok ? null : 'پرداخت توسط کاربر لغو شد.',
        ];
    }
}
