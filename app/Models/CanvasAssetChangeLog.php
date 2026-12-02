<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 2 (Axis 2) — one append-only row per real Canvas asset change.
 *
 * `summary_fa` is the customer-facing text (already humanised Persian
 * sentences, joined with «؛»); `changes` keeps the machine-readable
 * structural diff so a future UI can re-render or filter it.
 */
class CanvasAssetChangeLog extends Model
{
    public const SOURCE_SAAS_ADMIN   = 'saas_admin';
    public const SOURCE_THEME_UPDATE = 'theme_update';
    public const SOURCE_SITE_EDITOR  = 'site_editor';

    protected $fillable = [
        'asset_kind',
        'asset_slug',
        'version_from',
        'version_to',
        'source',
        'actor_id',
        'changes',
        'summary_fa',
        'fingerprint',
        'occurred_at',
    ];

    protected $casts = [
        'changes'     => 'array',
        'occurred_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getSourceLabelAttribute(): string
    {
        return match ($this->source) {
            self::SOURCE_SAAS_ADMIN   => 'پنل مدیریت ساس',
            self::SOURCE_THEME_UPDATE => 'به‌روزرسانی قالب',
            self::SOURCE_SITE_EDITOR  => 'ویرایشگر سایت',
            default                   => 'نامشخص',
        };
    }

    public function scopeForAsset($query, string $kind, string $slug)
    {
        return $query->where('asset_kind', $kind)->where('asset_slug', $slug);
    }
}
