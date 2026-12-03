<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SaasPackage extends Model
{
    public const CYCLE_ONE_TIME = 'one_time';
    public const CYCLE_MONTHLY = 'monthly';
    public const CYCLE_YEARLY = 'yearly';

    public const CHECKOUT_DIRECT = 'direct_payment';
    public const CHECKOUT_REQUEST = 'order_request';

    protected $fillable = [
        'category_id',
        'title',
        'slug',
        'subtitle',
        'description',
        'price',
        'discount_price',
        'billing_cycle',
        'delivery_days',
        'features',
        'badge_text',
        'is_featured',
        'checkout_mode',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'price' => 'integer',
        'discount_price' => 'integer',
        'delivery_days' => 'integer',
        'features' => 'array',
        'is_featured' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(SaasPackageCategory::class, 'category_id');
    }

    public function orders(): HasMany
    {
        return $this->hasMany(SaasPackageOrder::class, 'saas_package_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    public function getEffectivePriceAttribute(): int
    {
        $discount = $this->discount_price;
        if ($discount !== null && (int) $discount >= 0 && (int) $discount < (int) $this->price) {
            return (int) $discount;
        }

        return (int) $this->price;
    }

    public function getHasDiscountAttribute(): bool
    {
        return $this->discount_price !== null
            && (int) $this->discount_price >= 0
            && (int) $this->discount_price < (int) $this->price;
    }

    public function getDiscountPercentAttribute(): int
    {
        if (! $this->has_discount || (int) $this->price <= 0) {
            return 0;
        }

        return (int) round((((int) $this->price - (int) $this->discount_price) / (int) $this->price) * 100);
    }

    public function getBillingCycleLabelAttribute(): string
    {
        return match ($this->billing_cycle) {
            self::CYCLE_MONTHLY => 'ماهانه',
            self::CYCLE_YEARLY => 'سالانه',
            default => 'یک‌باره',
        };
    }

    public function getCheckoutModeLabelAttribute(): string
    {
        return $this->checkout_mode === self::CHECKOUT_DIRECT
            ? 'پرداخت آنلاین'
            : 'ثبت درخواست / پیش‌فاکتور';
    }

    /**
     * @return array<int, string>
     */
    public function getFeatureListAttribute(): array
    {
        $features = $this->features;

        if (is_string($features)) {
            $features = json_decode($features, true) ?: [];
        }

        if (! is_array($features)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($item) => is_string($item) ? trim($item) : '',
            $features
        ), static fn ($item) => $item !== ''));
    }
}
