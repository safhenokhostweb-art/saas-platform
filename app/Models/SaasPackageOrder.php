<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaasPackageOrder extends Model
{
    public const STATUS_NEW = 'new';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_UNPAID = 'unpaid';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_FAILED = 'failed';

    protected $fillable = [
        'order_number',
        'saas_package_id',
        'site_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'domain_or_business',
        'notes',
        'amount',
        'checkout_mode',
        'payment_status',
        'gateway_ref',
        'status',
        'admin_notes',
    ];

    protected $casts = [
        'saas_package_id' => 'integer',
        'site_id' => 'integer',
        'amount' => 'integer',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(SaasPackage::class, 'saas_package_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class, 'site_id');
    }

    public function scopeForSite(Builder $query, int $siteId): Builder
    {
        return $query->where('site_id', $siteId);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_IN_REVIEW => 'در حال بررسی',
            self::STATUS_IN_PROGRESS => 'در حال انجام',
            self::STATUS_COMPLETED => 'تکمیل‌شده',
            self::STATUS_CANCELLED => 'لغو‌شده',
            default => 'جدید',
        };
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return match ($this->payment_status) {
            self::PAYMENT_PAID => 'پرداخت‌شده',
            self::PAYMENT_FAILED => 'ناموفق',
            default => 'پرداخت‌نشده',
        };
    }

    public function getCheckoutModeLabelAttribute(): string
    {
        return $this->checkout_mode === SaasPackage::CHECKOUT_DIRECT
            ? 'پرداخت آنلاین'
            : 'درخواست پیش‌فاکتور';
    }
}
