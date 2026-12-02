<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 2 (Axis 1, part B) — one leaf of a Theme change set's structural diff.
 */
class ThemeChangeItem extends Model
{
    protected $fillable = [
        'change_set_id',
        'path',
        'kind',
        'old_value',
        'new_value',
        'label_fa',
    ];

    protected $casts = [
        'old_value' => 'array',
        'new_value' => 'array',
    ];

    public function changeSet(): BelongsTo
    {
        return $this->belongsTo(ThemeChangeSet::class, 'change_set_id');
    }
}
