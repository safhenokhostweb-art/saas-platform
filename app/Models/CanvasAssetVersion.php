<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CanvasAssetVersion extends Model
{
    protected $table = 'canvas_asset_versions';

    protected $fillable = [
        'asset_kind',
        'asset_slug',
        'asset_key',
        'version',
        'changelog',
        'is_current',
        'snapshot_summary',
        'published_by_admin_id',
        'published_at',
    ];

    public function getAssetKeyAttribute(): string
    {
        return $this->attributes['asset_slug'] ?? '';
    }

    public function setAssetKeyAttribute($value): void
    {
        $this->attributes['asset_slug'] = $value;
    }

    protected $casts = [
        'snapshot_summary' => 'array',
        'is_current'       => 'boolean',
        'published_at'     => 'datetime',
    ];

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by_admin_id');
    }

    /**
     * Phase 2 (Axis 2) — make one version the current one for its asset and
     * demote every sibling. The single place the `is_current` invariant is
     * enforced, used by both the manual publish endpoints and the recorder.
     */
    public static function promote(string $kind, string $slug, string $version): self
    {
        static::where('asset_kind', $kind)
            ->where('asset_slug', $slug)
            ->update(['is_current' => false]);

        $row = static::firstOrCreate(
            ['asset_kind' => $kind, 'asset_slug' => $slug, 'version' => $version],
            ['published_at' => now()]
        );

        $row->is_current = true;
        $row->save();

        return $row;
    }
}
