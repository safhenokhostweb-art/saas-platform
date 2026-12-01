<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Crypt;

class RemoteAgent extends Model
{
    protected $fillable = [
        'name', 'base_url', 'secret_key', 'secret_key_ciphertext', 'environment',
        'is_active', 'last_health_status', 'last_health_checked_at',
        'last_health_data', 'server_id', 'notes',
    ];

    protected $casts = [
        'is_active'              => 'boolean',
        'last_health_checked_at' => 'datetime',
        'last_health_data'       => 'array',
    ];

    protected $hidden = ['secret_key', 'secret_key_ciphertext'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function getDecryptedSecret(): string
    {
        $cipher = $this->secret_key_ciphertext ?: $this->secret_key;

        return Crypt::decryptString((string) $cipher);
    }

    public function setSecretKeyAttribute(string $value): void
    {
        $encrypted = Crypt::encryptString($value);
        $this->attributes['secret_key_ciphertext'] = $encrypted;
        // Legacy secret_key column is varchar(128); store fixed-length digest marker so writes never truncate
        $this->attributes['secret_key'] = 'cipher:' . hash('sha256', $encrypted);
    }

    public function isHealthy(): bool
    {
        return $this->last_health_status === 'healthy';
    }

    public function statusBadgeColor(): string
    {
        return match ($this->last_health_status) {
            'healthy'  => 'green',
            'degraded' => 'amber',
            'offline'  => 'red',
            default    => 'gray',
        };
    }
}
