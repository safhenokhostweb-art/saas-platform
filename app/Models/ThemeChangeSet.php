<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Phase 2 (Axis 1, part B) — one real Theme Builder save.
 *
 * A change set is the unit that answers three questions the platform could
 * not answer before: what changed (diff + Persian summary), was it safe to
 * release (Quality Gate report), and what did it release (ThemeRelease).
 */
class ThemeChangeSet extends Model
{
    public const STATUS_PENDING   = 'pending';
    public const STATUS_PUBLISHED = 'published';
    /** Recorded, but the Quality Gate refused to release it. */
    public const STATUS_DRAFT     = 'draft';

    public const SOURCE_CANVAS_SAVE           = 'canvas_save';
    public const SOURCE_CANVAS_GLOBAL_STYLES  = 'canvas_global_styles';
    public const SOURCE_CANVAS_ADD_PAGE       = 'canvas_add_page';
    public const SOURCE_CANVAS_REMOVE_PAGE    = 'canvas_remove_page';
    public const SOURCE_CANVAS_INSERT_TEMPLATE = 'canvas_insert_template';
    public const SOURCE_THEME_BUILDER_PUBLISH = 'theme_builder_publish';

    protected $fillable = [
        'theme_id',
        'version_from',
        'version_to',
        'status',
        'source',
        'summary_fa',
        'diff',
        'change_count',
        'gate_report_id',
        'failure_reason',
        'release_id',
        'created_by',
        'published_at',
    ];

    protected $casts = [
        'diff'         => 'array',
        'published_at' => 'datetime',
        'change_count' => 'integer',
    ];

    public function theme(): BelongsTo
    {
        return $this->belongsTo(Theme::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ThemeChangeItem::class, 'change_set_id');
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(ThemeRelease::class, 'release_id');
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function getSourceLabelAttribute(): string
    {
        return match ($this->source) {
            self::SOURCE_CANVAS_SAVE            => 'ذخیره ویرایشگر Canvas',
            self::SOURCE_CANVAS_GLOBAL_STYLES   => 'تغییر استایل سراسری',
            self::SOURCE_CANVAS_ADD_PAGE        => 'افزودن صفحه',
            self::SOURCE_CANVAS_REMOVE_PAGE     => 'حذف صفحه',
            self::SOURCE_CANVAS_INSERT_TEMPLATE => 'درج قالب آماده',
            self::SOURCE_THEME_BUILDER_PUBLISH  => 'انتشار دستی تم‌بیلدر',
            default                             => 'نامشخص',
        };
    }
}
