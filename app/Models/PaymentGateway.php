<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentGateway extends Model
{
    protected $fillable = [
        'name',
        'driver',
        'config',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'config' => \App\Casts\EncryptedConfigCast::class,
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    public const DRIVER_ZARINPAL = 'zarinpal';
    public const DRIVER_IDPAY = 'idpay';
    public const DRIVER_MELLI = 'melli';

    public static function drivers(): array
    {
        return [
            self::DRIVER_ZARINPAL => 'زرین‌پال',
            self::DRIVER_IDPAY => 'آی‌دی‌پی',
            self::DRIVER_MELLI => 'بانک ملی (سداد)',
        ];
    }

    public static function configFields(string $driver): array
    {
        return match ($driver) {
            self::DRIVER_ZARINPAL => [
                'merchant_id' => [
                    'label' => 'مرچنت کد (Merchant ID)',
                    'type' => 'secret',
                    'required' => true,
                    'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
                    'help' => 'کد ۳۶ کاراکتری پذیرنده دریافتی از پنل زرین‌پال.',
                    'dir' => 'ltr',
                    'default' => '',
                    'rules' => ['string', 'max:255'],
                ],
                'sandbox' => [
                    'label' => 'حالت تست (سندباکس)',
                    'type' => 'boolean',
                    'required' => false,
                    'help' => 'در حالت فعال، تراکنش‌ها به محیط آزمایشی زرین‌پال ارسال می‌شوند.',
                    'default' => true,
                    'rules' => ['boolean'],
                ],
            ],
            self::DRIVER_IDPAY => [
                'api_key' => [
                    'label' => 'کلید API (API Key)',
                    'type' => 'secret',
                    'required' => true,
                    'placeholder' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
                    'help' => 'کلید API دریافتی از پنل وب‌سرویس آی‌دی‌پی.',
                    'dir' => 'ltr',
                    'default' => '',
                    'rules' => ['string', 'max:255'],
                ],
                'sandbox' => [
                    'label' => 'حالت تست (سندباکس)',
                    'type' => 'boolean',
                    'required' => false,
                    'help' => 'در حالت فعال، هدر X-SANDBOX برای تست بدون پرداخت واقعی ارسال می‌شود.',
                    'default' => true,
                    'rules' => ['boolean'],
                ],
            ],
            self::DRIVER_MELLI => [
                'merchant_id' => [
                    'label' => 'شناسه پذیرنده (Merchant ID)',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'مثلاً 000000140224193',
                    'help' => 'شناسه پذیرنده اختصاص‌یافته توسط شرکت پرداخت الکترونیک سداد (بانک ملی).',
                    'dir' => 'ltr',
                    'default' => '',
                    'rules' => ['string', 'max:64'],
                ],
                'terminal_id' => [
                    'label' => 'شناسه پایانه (Terminal ID)',
                    'type' => 'text',
                    'required' => true,
                    'placeholder' => 'مثلاً 24001234',
                    'help' => 'شماره پایانه دریافتی از درگاه سداد بانک ملی.',
                    'dir' => 'ltr',
                    'default' => '',
                    'rules' => ['string', 'max:64'],
                ],
                'transaction_key' => [
                    'label' => 'کلید تراکنش (Transaction Key)',
                    'type' => 'secret',
                    'required' => true,
                    'placeholder' => 'کلید Base64 امضای دیجیتال سداد',
                    'help' => 'کلید محرمانه تراکنش (Key) جهت رمزنگاری SignData و تأیید پرداخت.',
                    'dir' => 'ltr',
                    'default' => '',
                    'rules' => ['string', 'max:512'],
                ],
                'sandbox' => [
                    'label' => 'حالت تست (سندباکس)',
                    'type' => 'boolean',
                    'required' => false,
                    'help' => 'در صورت استفاده از محیط آزمایشی، این گزینه را فعال کنید.',
                    'default' => false,
                    'rules' => ['boolean'],
                ],
            ],
            default => [],
        };
    }

    public static function allDriverFields(): array
    {
        $all = [];
        foreach (array_keys(self::drivers()) as $driver) {
            $all[$driver] = self::configFields($driver);
        }

        return $all;
    }

    public function getDriverLabelAttribute(): string
    {
        return self::drivers()[$this->driver] ?? $this->driver;
    }

    public function sites()
    {
        return $this->hasMany(Site::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public static function getDefault(): ?self
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('payment_gateways')) {
            return null;
        }
        return static::where('is_active', true)->where('is_default', true)->first()
            ?? static::where('is_active', true)->orderBy('sort_order')->first();
    }
}
