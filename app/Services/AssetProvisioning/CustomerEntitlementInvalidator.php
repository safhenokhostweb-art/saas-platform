<?php

namespace App\Services\AssetProvisioning;

use App\Models\Site;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * ADR-087 follow-up: push a grant/revoke to the customer site immediately.
 *
 * The platform's entitlement API is uncached and reads the database, but the
 * customer site caches the answer (site.platform_config_cache_ttl). Clearing
 * only the platform-side cache therefore left a revoked header usable, and a
 * freshly granted one invisible, until that TTL expired.
 *
 * The call reuses the existing provisioning trust boundary: the customer site
 * already exposes a `provision.secret` route group authenticated with
 * X-Provision-Secret. It is best-effort — a broken/unreachable tenant must
 * never make the platform grant/revoke fail.
 */
class CustomerEntitlementInvalidator
{
    public static function ping(?int $siteId): void
    {
        if ($siteId === null || $siteId <= 0) {
            return;
        }

        $secret = (string) config('services.customer_provision_secret', '');
        if ($secret === '') {
            return;
        }

        try {
            $site = Site::query()->find($siteId);
            $domain = $site?->getDomain();
            if (! $domain) {
                return;
            }

            $base = str_starts_with($domain, 'http') ? rtrim($domain, '/') : 'https://' . rtrim($domain, '/');

            Http::withHeaders([
                'X-Provision-Secret' => $secret,
                'Accept' => 'application/json',
            ])->timeout(4)->post($base . '/builder/api/entitlements/invalidate', [
                'site_id' => $siteId,
            ]);
        } catch (\Throwable $e) {
            // Best-effort only: the platform state is already correct, and
            // the customer site still has its short safety TTL.
            Log::warning('asset_entitlements.invalidate_ping_failed', [
                'site_id' => $siteId,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
