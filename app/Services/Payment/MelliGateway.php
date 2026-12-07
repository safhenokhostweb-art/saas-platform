<?php

namespace App\Services\Payment;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * درگاه پرداخت اینترنتی بانک ملی ایران (سداد / Sadad IPG).
 */
class MelliGateway implements PaymentGatewayInterface
{
    private const REQUEST_URL = 'https://sadad.shaparak.ir/vpg/api/v0/Request/PaymentRequest';
    private const START_PAY_URL = 'https://sadad.shaparak.ir/VPG/Purchase?Token=';
    private const VERIFY_URL = 'https://sadad.shaparak.ir/vpg/api/v0/Advice/Verify';

    protected string $merchantId;
    protected string $terminalId;
    protected string $transactionKey;
    protected bool $sandbox;

    /**
     * @param array{merchant_id?: string, terminal_id?: string, transaction_key?: string, sandbox?: bool} $config
     */
    public function __construct(array $config = [])
    {
        $this->merchantId = trim((string) ($config['merchant_id'] ?? config('services.melli.merchant_id', '')));
        $this->terminalId = trim((string) ($config['terminal_id'] ?? config('services.melli.terminal_id', '')));
        $this->transactionKey = trim((string) ($config['transaction_key'] ?? config('services.melli.transaction_key', '')));
        $this->sandbox = isset($config['sandbox'])
            ? (bool) $config['sandbox']
            : (bool) config('services.melli.sandbox', false);
    }

    public function name(): string
    {
        return 'melli';
    }

    public function isConfigured(): bool
    {
        return $this->merchantId !== ''
            && $this->terminalId !== ''
            && $this->transactionKey !== '';
    }

    /**
     * @return array{success: bool, authority?: string, redirect_url?: string, error?: string}
     */
    public function request(int $amountRial, string $callbackUrl, string $description, ?string $orderId = null): array
    {
        if (!$this->isConfigured()) {
            Log::warning('Melli: gateway credentials are incomplete');
            return [
                'success' => false,
                'error' => 'اطلاعات درگاه بانک ملی (شناسه پذیرنده، شناسه پایانه یا کلید تراکنش) کامل نیست.',
            ];
        }

        if ($amountRial <= 0) {
            return ['success' => false, 'error' => 'مبلغ پرداخت باید بیشتر از صفر باشد.'];
        }

        $orderId = $orderId !== null && trim($orderId) !== ''
            ? trim($orderId)
            : (string) (int) (microtime(true) * 1000);

        $signData = $this->signData("{$this->terminalId};{$orderId};{$amountRial}");
        if ($signData === null) {
            Log::warning('Melli: failed to encrypt SignData for payment request');
            return ['success' => false, 'error' => 'کلید تراکنش بانک ملی نامعتبر است.'];
        }

        $payload = [
            'TerminalId' => $this->terminalId,
            'MerchantId' => $this->merchantId,
            'Amount' => $amountRial,
            'SignData' => $signData,
            'ReturnUrl' => $callbackUrl,
            'LocalDateTime' => date('m/d/Y g:i:s a'),
            'OrderId' => $orderId,
            'AdditionalData' => mb_substr($description, 0, 200),
        ];

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->post(self::REQUEST_URL, $payload);

            $data = $response->json();
            if (!is_array($data)) {
                Log::error('Melli request invalid JSON response', ['status' => $response->status()]);
                return ['success' => false, 'error' => 'پاسخ نامعتبر از درگاه بانک ملی دریافت شد.'];
            }

            $resCode = isset($data['ResCode']) ? (string) $data['ResCode'] : '';
            $token = (string) ($data['Token'] ?? '');

            if ($response->successful() && $resCode === '0' && $token !== '') {
                return [
                    'success' => true,
                    'authority' => $token,
                    'redirect_url' => self::START_PAY_URL . urlencode($token),
                ];
            }

            $errorMsg = trim((string) ($data['Description'] ?? ''));
            if ($errorMsg === '') {
                $errorMsg = $this->translateResCode($resCode);
            }

            Log::warning('Melli payment request failed', [
                'res_code' => $resCode,
                'order_id' => $orderId,
            ]);

            return ['success' => false, 'error' => $errorMsg];
        } catch (\Throwable $e) {
            Log::error('Melli request exception', ['message' => $e->getMessage()]);
            return ['success' => false, 'error' => 'خطا در ارتباط با درگاه پرداخت بانک ملی.'];
        }
    }

    /**
     * @return array{verified: bool, ref?: string, error?: string}
     */
    public function verify(string $authority, int $amountRial, ?string $orderId = null): array
    {
        if (!$this->isConfigured()) {
            return ['verified' => false, 'error' => 'تنظیمات درگاه بانک ملی کامل نیست.'];
        }

        if (trim($authority) === '') {
            return ['verified' => false, 'error' => 'توکن تراکنش بانک ملی ارسال نشده است.'];
        }

        $signData = $this->signData($authority);
        if ($signData === null) {
            return ['verified' => false, 'error' => 'کلید تراکنش بانک ملی نامعتبر است.'];
        }

        $payload = [
            'Token' => $authority,
            'SignData' => $signData,
        ];

        try {
            $response = Http::timeout(15)
                ->acceptJson()
                ->asJson()
                ->post(self::VERIFY_URL, $payload);

            $data = $response->json();
            if (!is_array($data)) {
                Log::error('Melli verify invalid JSON response', ['status' => $response->status()]);
                return ['verified' => false, 'error' => 'پاسخ نامعتبر هنگام تأیید پرداخت بانک ملی.'];
            }

            $resCode = isset($data['ResCode']) ? (string) $data['ResCode'] : '';
            if (!$response->successful() || $resCode !== '0') {
                $errorMsg = trim((string) ($data['Description'] ?? ''));
                return [
                    'verified' => false,
                    'error' => $errorMsg !== '' ? $errorMsg : $this->translateResCode($resCode),
                ];
            }

            if (isset($data['Amount']) && (int) $data['Amount'] !== $amountRial) {
                Log::warning('Melli verify amount mismatch', [
                    'expected' => $amountRial,
                    'actual' => (int) $data['Amount'],
                ]);
                return ['verified' => false, 'error' => 'مبلغ تأیید شده با مبلغ سفارش مطابقت ندارد.'];
            }

            $ref = (string) ($data['RetrivalRefNo'] ?? $data['RetrievalRefNo'] ?? $data['SystemTraceNo'] ?? $authority);

            return [
                'verified' => true,
                'ref' => $ref,
            ];
        } catch (\Throwable $e) {
            Log::error('Melli verify exception', ['message' => $e->getMessage()]);
            return ['verified' => false, 'error' => 'خطا در تأیید پرداخت بانک ملی.'];
        }
    }

    /**
     * رمزنگاری SignData با الگوریتم 3DES (ECB / PKCS7) مطابق استاندارد سداد بانک ملی.
     */
    protected function signData(string $data): ?string
    {
        $rawKey = base64_decode($this->transactionKey, true);
        if ($rawKey === false || $rawKey === '') {
            return null;
        }

        // Support 16-byte 2-key 3DES by expanding to 24-byte 3-key 3DES (K1-K2-K1)
        if (strlen($rawKey) === 16) {
            $rawKey .= substr($rawKey, 0, 8);
        }

        if (strlen($rawKey) !== 24) {
            return null;
        }

        $encrypted = openssl_encrypt($data, 'des-ede3', $rawKey, OPENSSL_RAW_DATA);
        if ($encrypted === false) {
            return null;
        }

        return base64_encode($encrypted);
    }

    protected function translateResCode(string $code): string
    {
        return match ($code) {
            '0' => 'عملیات با موفقیت انجام شد.',
            '-1' => 'خطای سیستمی یا پارامترهای ارسالی نامعتبر است.',
            '3' => 'پذیرنده کارت فعال نیست.',
            '12' => 'تراکنش نامعتبر است.',
            '23' => 'پذیرنده نا معتبر است.',
            '51' => 'موجودی حساب کافی نیست.',
            '54' => 'تاریخ انقضای کارت سپری شده است.',
            '55' => 'رمز کارت اشتباه است.',
            '61' => 'مبلغ بیش از حد مجاز است.',
            '91' => 'پاسخی از صادرکننده کارت دریافت نشد.',
            '100' => 'درخواست با این مشخصات قبلاً ثبت شده است.',
            '101' => 'تراکنش قبلاً تأیید شده است.',
            '102' => 'تراکنش توسط کاربر لغو شد.',
            '103' => 'مهلت زمانی پرداخت به پایان رسیده است.',
            default => $code !== '' ? "خطای درگاه بانک ملی (کد {$code})" : 'خطا در درگاه بانک ملی.',
        };
    }
}
