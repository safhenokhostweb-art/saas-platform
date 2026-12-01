<?php

namespace App\Models\Infrastructure;

use App\Models\Setting;
use App\Services\CustomerInstallation\CredentialVault;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class DnsProviderSetting extends Model
{
    protected $table = 'dns_provider_settings';

    protected $fillable = [
        'provider',
        'root_domain',
        'api_token_encrypted',
        'api_base_url',
        'is_active',
        'cloud_proxy',
        'default_ttl',
        'health_status',
        'health_message',
        'health_checked_at',
    ];

    protected $hidden = ['api_token_encrypted'];

    protected $casts = [
        'is_active'         => 'boolean',
        'cloud_proxy'       => 'boolean',
        'default_ttl'       => 'integer',
        'health_checked_at' => 'datetime',
    ];

    /** Returns the first active DNS provider setting, or an env-backed virtual setting if configured. */
    public static function active(): ?self
    {
        $row = static::where('is_active', true)->first();
        if ($row) {
            return $row;
        }

        $fallbackToken = static::resolveFallbackToken();
        $fallbackDomain = trim((string) config('services.arvancloud.root_domain', ''), '. ');
        if ($fallbackToken !== null && $fallbackDomain !== '') {
            return new self([
                'provider'    => 'arvan',
                'root_domain' => $fallbackDomain,
                'is_active'   => true,
                'cloud_proxy' => false,
                'default_ttl' => 120,
            ]);
        }

        return null;
    }

    /** Strip accidental "apikey " prefix. */
    public static function normalizeToken(string $raw): string
    {
        return trim((string) preg_replace('/^apikey\s+/i', '', trim($raw)));
    }

    /** Resolve fallback token from panel Setting or .env (ARVANCLOUD_API_KEY). */
    public static function resolveFallbackToken(): ?string
    {
        $fromSetting = Setting::get('arvancloud_api_key', '');
        if (is_string($fromSetting) && trim($fromSetting) !== '') {
            return static::normalizeToken($fromSetting);
        }

        $fromConfig = (string) config('services.arvancloud.api_key', '');
        if (trim($fromConfig) !== '') {
            return static::normalizeToken($fromConfig);
        }

        return null;
    }

    /** Encrypt and store a plain-text API token. */
    public function setToken(string $plainToken): void
    {
        $vault = app(CredentialVault::class);
        $this->api_token_encrypted = $vault->encrypt(static::normalizeToken($plainToken));
    }

    /** Decrypt DB token or fall back to panel/env token. Throws if neither is configured. */
    public function getDecryptedToken(): string
    {
        if (!empty($this->api_token_encrypted)) {
            $vault = app(CredentialVault::class);
            $decrypted = $vault->decrypt($this->api_token_encrypted);
            if (trim($decrypted) !== '') {
                return static::normalizeToken($decrypted);
            }
        }

        $fallback = static::resolveFallbackToken();
        if ($fallback !== null) {
            return $fallback;
        }

        throw new RuntimeException('کلید API آروان‌کلاد پیکربندی نشده است (ARVANCLOUD_API_KEY یا تنظیمات پنل).');
    }

    public function hasToken(): bool
    {
        return !empty($this->api_token_encrypted) || static::resolveFallbackToken() !== null;
    }

    /** True if active with a usable token (DB or .env) and a domain or Arvan API access. */
    public function isReady(): bool
    {
        return $this->is_active && $this->hasToken() && !empty($this->root_domain);
    }

    public function healthBadge(): string
    {
        return match ($this->health_status) {
            'ok'    => 'badge-success',
            'error' => 'badge-danger',
            default => 'badge-secondary',
        };
    }
}
