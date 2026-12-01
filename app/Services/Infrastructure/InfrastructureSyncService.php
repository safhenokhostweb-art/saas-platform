<?php

namespace App\Services\Infrastructure;

use App\Models\CustomerInstallation;
use App\Models\CustomerRemoteServer;
use App\Models\Infrastructure\InfraDatabaseServer;
use App\Models\Infrastructure\InfraDomain;
use App\Models\Infrastructure\InfraServer;
use App\Models\Infrastructure\InfraSiteHealthLog;
use App\Models\RemoteAgent;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Services\DevOps\ServerMetricsCollector;
use App\Services\Onboarding\OnboardingDomainPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Single-Source-of-Truth synchronization bridge between live site onboarding,
 * domain/SSL provisioning, remote servers, resource quotas, and the
 * Infrastructure Management dashboard tables.
 */
class InfrastructureSyncService
{
    public function __construct(
        private readonly ServerMetricsCollector $metrics,
    ) {}

    /**
     * Synchronize a Site (and its primary/secondary domains, server link, and DB record)
     * into InfraDomain / InfraDatabaseServer / InfraServer.
     */
    public function syncSite(Site $site): ?InfraDomain
    {
        try {
            $installation = $this->latestInstallationForSite($site->id);
            $infraServer = $installation?->remoteServer
                ? $this->syncRemoteServer($installation->remoteServer)
                : null;

            if ($infraServer && $installation?->isComplete()) {
                $infraServer->forceFill(['last_deployment_at' => $installation->completed_at ?? now()])->save();
            }

            $domainName = $this->normalizeHost((string) $site->domain);
            $primarySiteDomain = SiteDomain::query()
                ->where('site_id', $site->id)
                ->where('role', SiteDomain::ROLE_PRIMARY)
                ->first();

            $syncedDomain = null;
            if ($domainName !== '') {
                $syncedDomain = $this->upsertInfraDomain(
                    domain: $domainName,
                    site: $site,
                    serverId: $infraServer?->id,
                    siteDomain: $primarySiteDomain,
                );
            }

            // Also mirror any pending or alias domains tracked in site_domains
            $otherDomains = SiteDomain::query()
                ->where('site_id', $site->id)
                ->where('role', '!=', SiteDomain::ROLE_PRIMARY)
                ->get();

            foreach ($otherDomains as $row) {
                $host = $this->normalizeHost((string) $row->domain);
                if ($host !== '' && $host !== $domainName) {
                    $this->upsertInfraDomain($host, $site, $infraServer?->id, $row);
                }
            }

            // Mirror database connection metadata when present on the site
            $dbHost = trim((string) $site->db_host);
            if ($dbHost !== '' && Schema::hasTable('infra_database_servers')) {
                $dbName = 'دیتابیس ' . ($site->title ?: $domainName ?: ('Site #' . $site->id));
                InfraDatabaseServer::updateOrCreate(
                    ['name' => $dbName, 'host' => $dbHost],
                    [
                        'server_id'   => $infraServer?->id,
                        'engine'      => 'mysql',
                        'environment' => 'production',
                        'status'      => ($site->is_active && ($site->lifecycle_status ?? Site::LIFECYCLE_ACTIVE) === Site::LIFECYCLE_ACTIVE)
                            ? 'online'
                            : 'offline',
                        'is_active'   => (bool) $site->is_active,
                    ]
                );
            }

            return $syncedDomain;
        } catch (\Throwable $e) {
            Log::warning('InfrastructureSyncService::syncSite failed', [
                'site_id' => $site->id,
                'error'   => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Mark infrastructure entries inactive when a site is deleted.
     */
    public function deactivateSite(Site $site): void
    {
        try {
            InfraDomain::query()
                ->where('site_id', $site->id)
                ->update(['status' => 'inactive']);
        } catch (\Throwable $e) {
            Log::warning('InfrastructureSyncService::deactivateSite failed', [
                'site_id' => $site->id,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    /**
     * Synchronize a CustomerRemoteServer into infra_servers.
     */
    public function syncRemoteServer(CustomerRemoteServer $remote): ?InfraServer
    {
        try {
            if (!Schema::hasTable('infra_servers')) {
                return null;
            }

            $host = trim((string) $remote->host);
            $isIp = filter_var($host, FILTER_VALIDATE_IP) !== false;

            $existing = InfraServer::query()
                ->where(function ($q) use ($host, $remote) {
                    if ($host !== '') {
                        $q->where('ip_address', $host)
                            ->orWhere('hostname', $host);
                    }
                    if (!empty($remote->label)) {
                        $q->orWhere('name', $remote->label);
                    }
                })
                ->first();

            $status = match ($remote->last_test_result) {
                'success' => 'online',
                'failed'  => 'offline',
                default   => $existing?->status ?? 'unknown',
            };

            $payload = [
                'name'            => $remote->label ?: ($host ?: 'Server #' . $remote->id),
                'hostname'        => !$isIp && $host !== '' ? $host : ($existing?->hostname ?: ($remote->domain ?: null)),
                'ip_address'      => $isIp ? $host : ($existing?->ip_address ?: null),
                'environment'     => $existing?->environment ?: 'production',
                'roles'           => $existing?->roles ?: ['application'],
                'provider'        => $existing?->provider ?: strtoupper((string) $remote->type),
                'status'          => $status,
                'last_checked_at' => $remote->last_tested_at ?? $existing?->last_checked_at,
                'is_active'       => $existing ? (bool) $existing->is_active : true,
            ];

            if ($existing) {
                $existing->update($payload);
                $infraServer = $existing;
            } else {
                $infraServer = InfraServer::create($payload);
            }

            Cache::forget("server_capacity:{$remote->id}");
            Cache::forget(ServerMetricsCollector::CACHE_KEY);

            return $infraServer;
        } catch (\Throwable $e) {
            Log::warning('InfrastructureSyncService::syncRemoteServer failed', [
                'remote_server_id' => $remote->id,
                'error'            => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Synchronize server + site + SSL after an installation completes or updates.
     */
    public function syncFromInstallation(CustomerInstallation $installation): void
    {
        try {
            $infraServer = $installation->remoteServer
                ? $this->syncRemoteServer($installation->remoteServer)
                : null;

            if ($infraServer && $installation->isComplete()) {
                $infraServer->update(['last_deployment_at' => $installation->completed_at ?? now()]);
            }

            if ($installation->site_id && ($site = Site::find($installation->site_id))) {
                $this->syncSite($site);
            }
        } catch (\Throwable $e) {
            Log::warning('InfrastructureSyncService::syncFromInstallation failed', [
                'installation_id' => $installation->id,
                'error'           => $e->getMessage(),
            ]);
        }
    }

    /**
     * Synchronize SSL certificate issuance/renewal directly onto InfraDomain.
     */
    public function syncSslStatus(
        Site $site,
        ?string $domain = null,
        bool $sslEnabled = true,
        ?string $sslProvider = null,
        $sslExpiresAt = null,
        string $sslStatus = 'valid',
    ): void {
        try {
            $host = $this->normalizeHost((string) ($domain ?: $site->domain));
            if ($host === '' || !Schema::hasTable('infra_domains')) {
                return;
            }

            $installation = $this->latestInstallationForSite($site->id);
            $infraServer = $installation?->remoteServer
                ? $this->syncRemoteServer($installation->remoteServer)
                : null;

            $computedSslStatus = $sslStatus;
            if ($sslEnabled && $sslExpiresAt instanceof \DateTimeInterface) {
                $daysLeft = (int) now()->diffInDays($sslExpiresAt, false);
                $computedSslStatus = $daysLeft < 0
                    ? 'expired'
                    : ($daysLeft <= 14 ? 'expiring_soon' : 'valid');
            }

            InfraDomain::updateOrCreate(
                ['domain' => $host],
                [
                    'type'               => 'tenant',
                    'site_id'            => $site->id,
                    'server_id'          => $infraServer?->id,
                    'ssl_enabled'        => $sslEnabled,
                    'ssl_provider'       => $sslProvider ?: 'Let\'s Encrypt',
                    'ssl_expires_at'     => $sslExpiresAt,
                    'ssl_status'         => $sslEnabled ? $computedSslStatus : 'unknown',
                    'status'             => 'active',
                    'redirects_to_https' => $sslEnabled,
                ]
            );
        } catch (\Throwable $e) {
            Log::warning('InfrastructureSyncService::syncSslStatus failed', [
                'site_id' => $site->id,
                'domain'  => $domain,
                'error'   => $e->getMessage(),
            ]);
        }
    }

    /**
     * Synchronize after a resource allocation / quota change for a site.
     */
    public function syncResourceAllocation(Site $site): void
    {
        $this->syncSite($site);

        Cache::forget(ServerMetricsCollector::CACHE_KEY);

        $installation = $this->latestInstallationForSite($site->id);
        if ($installation?->remote_server_id) {
            Cache::forget("server_capacity:{$installation->remote_server_id}");
        }
    }

    /**
     * Non-blocking live hardware, SSL, and site health snapshot for the overview poller.
     *
     * @return array<string, mixed>
     */
    public function liveSnapshot(bool $freshMetrics = false): array
    {
        $metrics = $this->metrics->collect($freshMetrics);

        $serversCount   = Schema::hasTable('infra_servers') ? InfraServer::where('is_active', true)->count() : 0;
        $onlineServers  = Schema::hasTable('infra_servers') ? InfraServer::where('status', 'online')->count() : 0;
        $offlineServers = Schema::hasTable('infra_servers') ? InfraServer::where('status', 'offline')->count() : 0;
        $domainsCount   = Schema::hasTable('infra_domains') ? InfraDomain::count() : 0;
        $sslValidCount  = Schema::hasTable('infra_domains') ? InfraDomain::where('ssl_enabled', true)->where('ssl_status', 'valid')->count() : 0;
        $sslExpiring    = Schema::hasTable('infra_domains')
            ? InfraDomain::where('ssl_enabled', true)
                ->whereNotNull('ssl_expires_at')
                ->whereDate('ssl_expires_at', '<=', now()->addDays(14))
                ->whereDate('ssl_expires_at', '>=', now())
                ->count()
            : 0;
        $expiringDomains = Schema::hasTable('infra_domains')
            ? InfraDomain::whereNotNull('expires_at')
                ->whereDate('expires_at', '<=', now()->addDays(30))
                ->whereDate('expires_at', '>=', now())
                ->count()
            : 0;

        $agents = Schema::hasTable('remote_agents')
            ? RemoteAgent::query()->where('is_active', true)->orderBy('name')->get()->map(fn (RemoteAgent $a) => [
                'id'           => $a->id,
                'name'         => $a->name,
                'environment'  => $a->environment,
                'status'       => $a->last_health_status ?? 'unknown',
                'checked_at'   => $a->last_health_checked_at?->toIso8601String(),
                'uptime'       => data_get($a->last_health_data, 'uptime'),
                'cpu_percent'  => data_get($a->last_health_data, 'cpu_percent'),
                'ram_percent'  => data_get($a->last_health_data, 'ram_percent'),
                'disk_percent' => data_get($a->last_health_data, 'disk_percent'),
            ])->values()->all()
            : [];

        $siteHealth = Schema::hasTable('infra_site_health_logs')
            ? InfraSiteHealthLog::query()
                ->with('site:id,title,domain')
                ->latestPerSite()
                ->orderByDesc('checked_at')
                ->limit(12)
                ->get()
                ->map(fn (InfraSiteHealthLog $log) => [
                    'site_id'          => $log->site_id,
                    'title'            => $log->site?->title ?? $log->domain,
                    'domain'           => $log->domain ?: $log->site?->domain,
                    'status'           => $log->status,
                    'http_status'      => $log->http_status,
                    'response_time_ms' => $log->response_time_ms,
                    'ssl_status'       => $log->ssl_status,
                    'ssl_days_left'    => $log->ssl_days_remaining,
                    'checked_at'       => $log->checked_at?->diffForHumans(),
                ])->values()->all()
            : [];

        return [
            'metrics' => [
                'cpu_percent'    => $metrics['cpu']['percent'] ?? null,
                'cpu_cores'      => $metrics['cpu']['cores'] ?? null,
                'cpu_load_1m'    => $metrics['cpu']['load_1m'] ?? null,
                'ram_percent'    => $metrics['memory']['used_percent'] ?? null,
                'ram_used_bytes' => $metrics['memory']['used_bytes'] ?? null,
                'ram_total_bytes'=> $metrics['memory']['total_bytes'] ?? null,
                'disk_percent'   => $metrics['disk']['used_percent'] ?? null,
                'disk_free_bytes'=> $metrics['disk']['free_bytes'] ?? null,
                'disk_total_bytes'=> $metrics['disk']['total_bytes'] ?? null,
                'collected_at'   => $metrics['collected_at'] ?? now()->toIso8601String(),
            ],
            'counters' => [
                'servers'          => $serversCount,
                'online_servers'   => $onlineServers,
                'offline_servers'  => $offlineServers,
                'domains'          => $domainsCount,
                'ssl_valid'        => $sslValidCount,
                'ssl_expiring'     => $sslExpiring,
                'expiring_domains' => $expiringDomains,
            ],
            'agents'       => $agents,
            'site_health'  => $siteHealth,
            'uptime'       => $this->readHostUptime(),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    private function upsertInfraDomain(string $domain, Site $site, ?int $serverId, ?SiteDomain $siteDomain): InfraDomain
    {
        $existing = InfraDomain::query()->where('domain', $domain)->first();

        $sslEnabled = $existing?->ssl_enabled ?? false;
        $sslStatus = $existing?->ssl_status ?? 'unknown';
        $sslExpires = $existing?->ssl_expires_at;
        $status = ($site->is_active && ($site->lifecycle_status ?? Site::LIFECYCLE_ACTIVE) === Site::LIFECYCLE_ACTIVE)
            ? 'active'
            : 'inactive';

        if ($siteDomain !== null) {
            if ($siteDomain->status === SiteDomain::STATUS_ACTIVE) {
                $sslEnabled = true;
                $sslExpires = $siteDomain->ssl_expires_at ?? $sslExpires;
                if ($sslExpires instanceof \DateTimeInterface) {
                    $days = (int) now()->diffInDays($sslExpires, false);
                    $sslStatus = $days < 0 ? 'expired' : ($days <= 14 ? 'expiring_soon' : 'valid');
                } else {
                    $sslStatus = 'valid';
                }
            } elseif ($siteDomain->status === SiteDomain::STATUS_FAILED) {
                $sslStatus = 'unknown';
            }

            if ($siteDomain->status === SiteDomain::STATUS_REDIRECT) {
                $status = 'active';
            }
        }

        return InfraDomain::updateOrCreate(
            ['domain' => $domain],
            [
                'type'               => $existing?->type ?: 'tenant',
                'site_id'            => $site->id,
                'server_id'          => $serverId ?? $existing?->server_id,
                'expires_at'         => $site->domain_expires_at ?? $existing?->expires_at,
                'ssl_enabled'        => $sslEnabled,
                'ssl_expires_at'     => $sslExpires,
                'ssl_status'         => $sslStatus,
                'status'             => $status,
                'redirects_to_https' => $sslEnabled ?: ($existing?->redirects_to_https ?? false),
            ]
        );
    }

    private function latestInstallationForSite(int $siteId): ?CustomerInstallation
    {
        return CustomerInstallation::query()
            ->with('remoteServer')
            ->where('site_id', $siteId)
            ->orderByDesc('id')
            ->first();
    }

    private function normalizeHost(string $host): string
    {
        if (class_exists(OnboardingDomainPolicy::class)) {
            return OnboardingDomainPolicy::normalizeHost($host);
        }

        return strtolower(trim($host));
    }

    private function readHostUptime(): ?string
    {
        try {
            if (is_readable('/proc/uptime')) {
                $raw = trim((string) @file_get_contents('/proc/uptime'));
                $seconds = (int) floor((float) explode(' ', $raw)[0]);
                if ($seconds > 0) {
                    $days = intdiv($seconds, 86400);
                    $hours = intdiv($seconds % 86400, 3600);
                    return $days > 0 ? "{$days} روز و {$hours} ساعت" : "{$hours} ساعت";
                }
            }
        } catch (\Throwable) {
        }

        return null;
    }
}
