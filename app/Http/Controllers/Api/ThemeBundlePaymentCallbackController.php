<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ThemeBundleOrder;
use App\Services\Payment\PaymentCallbackParser;
use App\Services\Payment\PaymentGatewayFactory;
use App\Services\Payment\PaymentGatewayResolver;
use Illuminate\Http\Request;

class ThemeBundlePaymentCallbackController extends Controller
{
    public function __construct(
        protected PaymentGatewayResolver $gatewayResolver,
        protected PaymentGatewayFactory  $gatewayFactory
    ) {}

    public function handle(Request $request)
    {
        // Detect gateway and authority from query or POST body
        $authority = $request->input('Authority')
            ?? $request->input('id')
            ?? $request->input('Token')
            ?? $request->input('token')
            ?? '';
        $orderId = $request->input('order_id')
            ?? $request->input('OrderId')
            ?? $request->input('orderId')
            ?? null;

        // Find pending order by gateway authority
        $order = ThemeBundleOrder::where('gateway_authority', $authority)
            ->where('status', ThemeBundleOrder::STATUS_PENDING)
            ->with('bundle')
            ->first();

        // Fallback: match via order_id param (IDPay style)
        if (!$order && $orderId) {
            $order = ThemeBundleOrder::find((int) $orderId);
            if ($order && $order->status !== ThemeBundleOrder::STATUS_PENDING) {
                $order = null;
            }
        }

        if (!$order) {
            return redirect('/admin/theme-marketplace')->with('error', 'سفارش باندل یافت نشد.');
        }

        $redirectBack = $order->redirect_back_url ?? '/admin/theme-marketplace/my-licenses';

        // Resolve gateway
        $gateway = null;
        if ($order->gateway) {
            try {
                $gateway = $this->gatewayFactory->fromName($order->gateway);
            } catch (\Throwable) {}
        }
        if (!$gateway) {
            $gateway = $this->gatewayResolver->resolveForSite($order->site_id);
        }

        $parsed = PaymentCallbackParser::parse($request, $gateway->name());
        if (!$parsed['ok']) {
            $order->update(['status' => ThemeBundleOrder::STATUS_FAILED]);
            return redirect($redirectBack)->with('error', $parsed['error'] ?? 'پرداخت باندل لغو یا ناموفق بود.');
        }

        $authority = (string) $parsed['authority'];
        $orderId = $parsed['order_id'] ?? $orderId;

        try {
            $verify = $gateway->verify($authority, $order->amount_rial, $orderId);

            if (empty($verify['verified'])) {
                $order->update(['status' => ThemeBundleOrder::STATUS_FAILED]);
                return redirect($redirectBack)->with('error', $verify['error'] ?? 'تایید پرداخت ناموفق بود.');
            }

            $order->update(['status' => ThemeBundleOrder::STATUS_PAID]);
            $count = $order->bundle->grantLicensesToSite($order->site_id);

            return redirect($redirectBack)->with('success', "باندل «{$order->bundle->name}» خریداری شد. {$count} لایسنس صادر گردید.");

        } catch (\Throwable) {
            $order->update(['status' => ThemeBundleOrder::STATUS_FAILED]);
            return redirect($redirectBack)->with('error', 'خطا در تایید پرداخت باندل.');
        }
    }
}
