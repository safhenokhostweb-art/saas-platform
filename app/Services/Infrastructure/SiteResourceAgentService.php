<?php

namespace App\Services\Infrastructure;

use App\Models\CustomerInstallation;
use App\Models\CustomerRemoteServer;
use App\Models\Infrastructure\InfraServer;
use App\Models\RemoteAgent;
use App\Models\Site;
use App\Models\SiteResourceLimit;
use App\Models\SiteResourceUsage;
use App\Models\TenantPruneAuditLog;
use App\Services\CustomerInstallation\Env\RemoteEnvFile;
use App\Services\DevOps\PrunePathGuard;
use App\Services\DevOps\TenantResourceGovernor;
use App\Services\DevOps\TenantTargetResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Per-Site Hardware Quota Manager + Server Agent Unused-File Audit & Safe Cleanup (Band 5).
 *
 * Bridges DB resource quotas (disk soft/hard, CPU cores, RAM, database size limit,
 * bandwidth) with the live site environment via active RemoteAgent HTTP endpoints
 * or TenantTargetResolver SSH drivers, while enforcing PrunePathGuard boundaries.
 */
class SiteResourceAgentService
{
    public const AUDIT_TOKEN_PREFIX = 'infra:site-audit:';
    public const SERVER_DISK_AUDIT_TOKEN_PREFIX = 'infra:server-disk-audit:';
    public const SERVER_DISK_AUDIT_CONSUMED_PREFIX = 'infra:server-disk-audit-consumed:';
    public const SERVER_DISK_AUDIT_TOKEN_TTL_SECONDS = 900;

    public const SERVER_DISK_ALLOWED_CATEGORIES = [
        'deploy_artifacts_releases',
        'system_webserver_logs',
        'package_build_caches',
        'temp_and_migrated_backups',
    ];

    /** Safe audit subdirectories keyed by category => [relative dirs, max_age_days, safety_level]. */
    private const AUDIT_CATEGORIES = [
        'temp' => [
            'dirs'         => ['storage/app/temp', 'storage/app/tmp', 'storage/app/livewire-tmp', 'tmp'],
            'min_age_days' => 1,
            'safety_level' => 'safe',
            'safety_label' => 'کاملاً ایمن',
            'label'        => 'فایل موقت',
        ],
        'expired_cache' => [
            'dirs'         => ['storage/framework/cache/data', 'storage/framework/views', 'storage/framework/sessions'],
            'min_age_days' => 2,
            'safety_level' => 'safe',
            'safety_label' => 'کاملاً ایمن',
            'label'        => 'کش / سشن منقضی',
        ],
        'old_logs' => [
            'dirs'         => ['storage/logs'],
            'min_age_days' => 7,
            'safety_level' => 'caution',
            'safety_label' => 'نیازمند بررسی (لاگ قدیمی)',
            'label'        => 'لاگ حجیم / قدیمی',
        ],
        'abandoned_backups' => [
            'dirs'         => ['storage/app/backups', 'storage/backups', 'backups'],
            'min_age_days' => 14,
            'safety_level' => 'review',
            'safety_label' => 'بکاپ رهاشده (با تایید)',
            'label'        => 'بکاپ رهاشده',
        ],
        'orphan_files' => [
            'dirs'         => ['storage/app/exports', 'storage/app/chunks', 'storage/debugbar'],
            'min_age_days' => 3,
            'safety_level' => 'safe',
            'safety_label' => 'کاملاً ایمن',
            'label'        => 'فایل یتیم / خروجی قدیمی',
        ],
    ];

    /** Directories and patterns that must NEVER be flagged or deleted. */
    private const FORBIDDEN_PREFIXES = [
        'app/', 'bootstrap/', 'config/', 'database/', 'resources/',
        'routes/', 'vendor/', 'node_modules/', '.git/',
        'public/', 'storage/app/public/', 'storage/app/uploads/',
        'storage/app/media/', 'storage/app/private/', 'storage/app/theme-assets/',
    ];

    public function __construct(
        private readonly TenantTargetResolver $targets,
        private readonly PrunePathGuard $guard,
        private readonly RemoteAgentClient $agentClient,
        private readonly TenantResourceGovernor $governor,
        private readonly InfrastructureSyncService $sync,
    ) {}

    /**
     * Build the per-site matrix showing live usage, hardware limits, server binding, and agent availability.
     *
     * @return list<array<string, mixed>>
     */
    public function listSitesMatrix(?string $search = null): array
    {
        $query = Site::query()
            ->where(function ($q) {
                $q->whereNull('lifecycle_status')
                    ->orWhere('lifecycle_status', '!=', Site::LIFECYCLE_DELETED);
            })
            ->orderByDesc('id');

        if ($search !== null && trim($search) !== '') {
            $term = '%' . trim($search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('title', 'like', $term)
                    ->orWhere('domain', 'like', $term);
            });
        }

        $sites = $query->get();
        if ($sites->isEmpty()) {
            return [];
        }

        $siteIds = $sites->pluck('id')->all();
        $usages = SiteResourceUsage::whereIn('site_id', $siteIds)->get()->keyBy('site_id');
        $limits = SiteResourceLimit::whereIn('site_id', $siteIds)->get()->keyBy('site_id');

        $installations = CustomerInstallation::with('remoteServer')
            ->whereIn('site_id', $siteIds)
            ->orderByDesc('id')
            ->get()
            ->groupBy('site_id')
            ->map(fn ($group) => $group->first());

        $lastPrunes = Schema::hasTable('tenant_prune_audit_logs')
            ? TenantPruneAuditLog::whereIn('site_id', $siteIds)
                ->where('mode', TenantPruneAuditLog::MODE_EXECUTE)
                ->orderByDesc('id')
                ->get()
                ->groupBy('site_id')
                ->map(fn ($g) => $g->first())
            : collect();

        $agents = Schema::hasTable('remote_agents')
            ? RemoteAgent::where('is_active', true)->get()
            : collect();

        $infraServers = Schema::hasTable('infra_servers')
            ? InfraServer::all()
            : collect();

        return $sites->map(function (Site $site) use ($usages, $limits, $installations, $lastPrunes, $agents, $infraServers) {
            $usage = $usages->get($site->id);
            $limit = $limits->get($site->id) ?? SiteResourceLimit::defaultForSite($site);
            $installation = $installations->get($site->id);
            $remoteServer = $installation?->remoteServer;

            $matchedAgent = $this->resolveAgentForServer($remoteServer, $agents, $infraServers);
            $diskUsedBytes = (int) ($usage?->disk_usage_bytes ?? $usage?->storage_bytes ?? 0);
            $softBytes = (int) $limit->effectiveDiskSoftLimit();
            $hardBytes = (int) $limit->effectiveDiskHardLimit();
            $ramBytes = (int) ($limit->memory_limit_bytes ?: 1073741824);
            $dbLimitBytes = (int) ($limit->db_limit_bytes ?: 0);
            $bwLimitBytes = (int) ($limit->bandwidth_limit_bytes ?: 10737418240);
            $cpuCores = (float) ($limit->cpu_cores_limit ?: 1.0);
            $prune = $lastPrunes->get($site->id);

            $diskPercent = $softBytes > 0 ? round(($diskUsedBytes / $softBytes) * 100, 1) : 0;

            return [
                'site_id'          => $site->id,
                'title'            => $site->title ?: $site->domain,
                'domain'           => $site->domain,
                'lifecycle_status' => $site->lifecycle_status ?: Site::LIFECYCLE_ACTIVE,
                'is_active'        => (bool) $site->is_active,
                'server_label'     => $remoteServer?->label,
                'server_host'      => $remoteServer?->host,
                'has_installation' => $installation !== null && $installation->isComplete(),
                'agent' => $matchedAgent ? [
                    'id'     => $matchedAgent->id,
                    'name'   => $matchedAgent->name,
                    'status' => $matchedAgent->last_health_status ?? 'unknown',
                ] : null,
                'usage' => [
                    'disk_bytes'      => $diskUsedBytes,
                    'disk_human'      => SiteResourceUsage::formatBytes($diskUsedBytes),
                    'db_bytes'        => (int) ($usage?->db_bytes ?? 0),
                    'db_human'        => SiteResourceUsage::formatBytes((int) ($usage?->db_bytes ?? 0)),
                    'backup_bytes'    => (int) ($usage?->backup_bytes ?? 0),
                    'bandwidth_bytes' => (int) ($usage?->bandwidth_bytes_monthly ?? 0),
                    'bandwidth_human' => SiteResourceUsage::formatBytes((int) ($usage?->bandwidth_bytes_monthly ?? 0)),
                    'file_count'      => (int) ($usage?->file_count ?? 0),
                    'disk_percent'    => $diskPercent,
                    'danger_level'    => $usage?->danger_level ?? 'unknown',
                    'audited_at'      => $usage?->disk_audited_at?->diffForHumans(),
                ],
                'limits' => [
                    'plan_name'         => $limit->plan_name ?? 'custom',
                    'disk_soft_mb'      => (int) round($softBytes / 1048576),
                    'disk_hard_mb'      => $hardBytes > 0 ? (int) round($hardBytes / 1048576) : null,
                    'cpu_cores'         => $cpuCores,
                    'ram_mb'            => (int) round($ramBytes / 1048576),
                    'db_limit_mb'       => $dbLimitBytes > 0 ? (int) round($dbLimitBytes / 1048576) : null,
                    'bandwidth_gb'      => round($bwLimitBytes / 1073741824, 2),
                ],
                'last_prune' => $prune ? [
                    'reclaimed_human' => SiteResourceUsage::formatBytes((int) $prune->reclaimed_bytes),
                    'items_count'     => (int) $prune->pruned_items_count,
                    'finished_at'     => $prune->finished_at?->diffForHumans(),
                ] : null,
            ];
        })->values()->all();
    }

    /**
     * Save per-site hardware quotas to DB and enforce them via RemoteAgent / SSH driver.
     *
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function updateSiteQuotas(Site $site, array $input): array
    {
        $diskSoftMb = (int) $input['disk_limit_mb'];
        $diskHardMb = !empty($input['disk_hard_limit_mb']) ? (int) $input['disk_hard_limit_mb'] : null;
        $cpuCores   = (float) $input['cpu_cores_limit'];
        $ramMb      = (int) $input['ram_limit_mb'];
        $dbMb       = !empty($input['db_limit_mb']) ? (int) $input['db_limit_mb'] : null;
        $bwGb       = (float) $input['bandwidth_limit_gb'];

        $limit = SiteResourceLimit::updateOrCreate(
            ['site_id' => $site->id],
            [
                'plan_name'             => 'custom',
                'storage_limit_bytes'   => $diskSoftMb * 1048576,
                'disk_soft_limit_bytes' => $diskSoftMb * 1048576,
                'disk_hard_limit_bytes' => $diskHardMb !== null ? $diskHardMb * 1048576 : null,
                'cpu_cores_limit'       => $cpuCores,
                'memory_limit_bytes'    => $ramMb * 1048576,
                'db_limit_bytes'        => $dbMb !== null ? $dbMb * 1048576 : null,
                'bandwidth_limit_bytes' => (int) round($bwGb * 1073741824),
            ]
        );

        $quotaPayload = [
            'site_id'            => $site->id,
            'domain'             => $site->domain,
            'disk_limit_mb'      => $diskSoftMb,
            'disk_hard_limit_mb' => $diskHardMb,
            'cpu_cores_limit'    => $cpuCores,
            'ram_limit_mb'       => $ramMb,
            'db_limit_mb'        => $dbMb,
            'bandwidth_limit_gb' => $bwGb,
        ];

        $pushResult = $this->pushQuotasToEnvironment($site, $quotaPayload);
        $this->sync->syncResourceAllocation($site);

        return [
            'ok'            => true,
            'limit'         => $limit->fresh(),
            'agent_synced'  => $pushResult['synced'],
            'agent_channel' => $pushResult['channel'],
            'agent_message' => $pushResult['message'],
        ];
    }

    /**
     * Ask the server agent (or SSH deployment driver) to scan unused files for a site.
     * Strictly filters paths through PrunePathGuard + core/media/.env exclusions.
     *
     * @return array<string, mixed>
     */
    public function auditUnusedFiles(Site $site, int $userId): array
    {
        $installation = CustomerInstallation::with('remoteServer')
            ->where('site_id', $site->id)
            ->where('status', 'complete')
            ->orderByDesc('id')
            ->first();

        $agent = $this->resolveAgentForServer($installation?->remoteServer);
        $target = null;

        try {
            $target = $this->targets->resolve($site);
        } catch (\Throwable $e) {
            if ($agent === null) {
                return [
                    'ok'      => false,
                    'message' => 'امکان اتصال به سرور یا ایجنت برای این سایت برقرار نشد: ' . $e->getMessage(),
                ];
            }
        }

        $webRoot = $target
            ? $this->guard->assertSafeWebRoot($target->webRoot)
            : ($installation?->remoteServer?->path
                ? rtrim((string) $installation->remoteServer->path, '/')
                : "/var/www/{$site->domain}");

        $items = [];
        $source = 'ssh_driver';

        if ($agent !== null) {
            $resp = $this->agentClient->auditSiteFiles($agent, [
                'site_id'  => $site->id,
                'domain'   => $site->domain,
                'web_root' => $webRoot,
            ]);

            if (!empty($resp['success']) && isset($resp['data']['items']) && is_array($resp['data']['items'])) {
                $source = 'remote_agent';
                $items = $this->sanitizeScannedItems($resp['data']['items'], $webRoot);
            }
        }

        if ($source !== 'remote_agent') {
            if ($target === null) {
                return [
                    'ok'      => false,
                    'message' => 'ایجنت HTTP در دسترس نبود و مقصد SSH کامل‌شده برای این سایت یافت نشد.',
                ];
            }

            try {
                $rawItems = $this->scanViaDriver($target->driver, $webRoot);
                $items = $this->sanitizeScannedItems($rawItems, $webRoot);
            } catch (\Throwable $e) {
                return [
                    'ok'      => false,
                    'message' => 'خطا در اسکن فایل‌های سایت روی سرور: ' . $e->getMessage(),
                ];
            }
        }

        usort($items, fn (array $a, array $b) => $b['size_bytes'] <=> $a['size_bytes']);

        $token = Str::random(48);
        $indexedMap = [];
        foreach ($items as $item) {
            $indexedMap[$item['id']] = $item;
        }

        Cache::put(self::AUDIT_TOKEN_PREFIX . $token, [
            'site_id'  => $site->id,
            'user_id'  => $userId,
            'web_root' => $webRoot,
            'source'   => $source,
            'agent_id' => $agent?->id,
            'items'    => $indexedMap,
        ], now()->addMinutes(15));

        $totalBytes = array_sum(array_column($items, 'size_bytes'));

        return [
            'ok'                      => true,
            'site_id'                 => $site->id,
            'domain'                  => $site->domain,
            'web_root'                => $webRoot,
            'source'                  => $source,
            'audit_token'             => $token,
            'items_count'             => count($items),
            'total_reclaimable_bytes' => $totalBytes,
            'total_reclaimable_human' => SiteResourceUsage::formatBytes($totalBytes),
            'items'                   => $items,
        ];
    }

    /**
     * Delete ONLY admin-selected approved paths verified against a single-use audit token
     * and re-checked through PrunePathGuard.
     *
     * @param list<string> $selectedIds
     * @return array<string, mixed>
     */
    public function cleanupApprovedFiles(Site $site, string $auditToken, array $selectedIds, int $userId): array
    {
        $grant = Cache::pull(self::AUDIT_TOKEN_PREFIX . $auditToken);

        if (!is_array($grant) || (int) $grant['site_id'] !== $site->id || (int) $grant['user_id'] !== $userId) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'توکن ممیزی نامعتبر یا منقضی شده است. لطفاً مجدداً «ممیزی فایل‌های بلااستفاده» را اجرا کنید.',
            ];
        }

        $webRoot = (string) ($grant['web_root'] ?? '');
        $itemsMap = (array) ($grant['items'] ?? []);

        $approvedItems = [];
        foreach ($selectedIds as $id) {
            if (!is_string($id) || !isset($itemsMap[$id])) {
                continue;
            }
            $item = $itemsMap[$id];
            if ($this->isSafeAuditPath((string) ($item['path'] ?? ''), $webRoot, (string) ($item['category'] ?? ''))) {
                $approvedItems[] = $item;
            }
        }

        if ($approvedItems === []) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'هیچ فایل معتبر و مجاز برای پاک‌سازی انتخاب نشده است.',
            ];
        }

        $startedAt = now();
        $paths = array_values(array_map(fn ($i) => $i['path'], $approvedItems));
        $deletedCount = 0;
        $reclaimedBytes = 0;
        $errorMsg = null;

        try {
            if (($grant['source'] ?? '') === 'remote_agent' && !empty($grant['agent_id'])) {
                $agent = RemoteAgent::find($grant['agent_id']);
                if ($agent === null) {
                    throw new \RuntimeException('ایجنت سرور مرتبط یافت نشد.');
                }

                $resp = $this->agentClient->cleanupSiteFiles($agent, [
                    'site_id'  => $site->id,
                    'domain'   => $site->domain,
                    'web_root' => $webRoot,
                    'paths'    => $paths,
                ]);

                if (empty($resp['success'])) {
                    throw new \RuntimeException($resp['data']['message'] ?? $resp['error'] ?? 'ایجنت درخواست پاک‌سازی را رد کرد.');
                }

                $deletedCount = (int) ($resp['data']['deleted_count'] ?? count($approvedItems));
                $reclaimedBytes = (int) ($resp['data']['reclaimed_bytes'] ?? array_sum(array_column($approvedItems, 'size_bytes')));
            } else {
                $target = $this->targets->resolve($site);
                $target->driver->connect();
                try {
                    foreach (array_chunk($approvedItems, 25) as $chunk) {
                        $escaped = implode(' ', array_map(fn ($i) => escapeshellarg($i['path']), $chunk));
                        $cmdResult = $target->driver->execute("rm -f -- {$escaped}");
                        if ($cmdResult->succeeded()) {
                            $deletedCount += count($chunk);
                            $reclaimedBytes += (int) array_sum(array_column($chunk, 'size_bytes'));
                        }
                    }
                } finally {
                    try {
                        $target->driver->disconnect();
                    } catch (\Throwable) {
                    }
                }
            }
        } catch (\Throwable $e) {
            $errorMsg = $e->getMessage();
        }

        $status = $errorMsg === null
            ? TenantPruneAuditLog::STATUS_COMPLETED
            : ($deletedCount > 0 ? TenantPruneAuditLog::STATUS_PARTIAL : TenantPruneAuditLog::STATUS_FAILED);

        $log = TenantPruneAuditLog::create([
            'site_id'            => $site->id,
            'triggered_by'       => TenantPruneAuditLog::TRIGGER_ADMIN,
            'user_id'            => $userId,
            'mode'               => TenantPruneAuditLog::MODE_EXECUTE,
            'profile'            => 'agent_cleanup',
            'status'             => $status,
            'reclaimed_bytes'    => $reclaimedBytes,
            'pruned_items_count' => $deletedCount,
            'details'            => ['paths' => array_slice($paths, 0, 100)],
            'error'              => $errorMsg,
            'started_at'         => $startedAt,
            'finished_at'        => now(),
        ]);

        // Refresh site disk usage immediately after cleanup
        $auditRefresh = null;
        if ($deletedCount > 0) {
            try {
                $auditRefresh = $this->governor->audit($site, true);
            } catch (\Throwable) {
            }
            $this->sync->syncResourceAllocation($site);
        }

        if ($status === TenantPruneAuditLog::STATUS_FAILED) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => 'پاک‌سازی ناموفق بود: ' . $errorMsg,
                'log'     => $log,
            ];
        }

        return [
            'ok'              => true,
            'status'          => 200,
            'message'         => "تعداد {$deletedCount} فایل پاک‌سازی شد و " . SiteResourceUsage::formatBytes($reclaimedBytes) . ' فضا آزاد گردید.',
            'deleted_count'   => $deletedCount,
            'reclaimed_bytes' => $reclaimedBytes,
            'reclaimed_human' => SiteResourceUsage::formatBytes($reclaimedBytes),
            'disk_refresh'    => $auditRefresh,
            'log_id'          => $log->id,
        ];
    }

    /**
     * Validate that a candidate path is strictly within safe audit paths and never hits protected/core/.env files.
     */
    public function isSafeAuditPath(string $path, string $webRoot, string $category = ''): bool
    {
        $root = rtrim($webRoot, '/');
        if ($root === '' || $path === '' || !str_starts_with($path, $root . '/')) {
            return false;
        }

        $relative = ltrim(substr($path, strlen($root)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            return false;
        }

        $base = basename($relative);
        if ($base === '.env' || str_starts_with($base, '.env.') || $base === '.htaccess' || $base === '.gitignore') {
            return false;
        }

        // Never delete database binaries or SQLite files; SQL dumps only allowed inside explicit backup dirs
        $ext = strtolower((string) pathinfo($base, PATHINFO_EXTENSION));
        if (in_array($ext, ['sqlite', 'sqlite3', 'db', 'ibd', 'frm'], true)) {
            return false;
        }
        if ($ext === 'sql' && $category !== 'abandoned_backups') {
            return false;
        }

        foreach (self::FORBIDDEN_PREFIXES as $prefix) {
            if (str_starts_with($relative, $prefix) || $relative === rtrim($prefix, '/')) {
                return false;
            }
        }

        // Verify via canonical PrunePathGuard against an explicitly matched category target dir
        $matchedTarget = null;
        foreach (self::AUDIT_CATEGORIES as $catKey => $meta) {
            if ($category !== '' && $category !== $catKey) {
                continue;
            }
            foreach ($meta['dirs'] as $dir) {
                if (str_starts_with($relative, $dir . '/')) {
                    try {
                        $matchedTarget = $this->guard->targetDirectory($root, $dir);
                    } catch (\Throwable) {
                        return false;
                    }
                    break 2;
                }
            }
        }

        if ($matchedTarget === null) {
            return false;
        }

        return $this->guard->rejectionReason($path, $matchedTarget, $root) === null;
    }

    // ─── Internals ───────────────────────────────────────────────────────────

    private function pushQuotasToEnvironment(Site $site, array $payload): array
    {
        $installation = CustomerInstallation::with('remoteServer')
            ->where('site_id', $site->id)
            ->where('status', 'complete')
            ->orderByDesc('id')
            ->first();

        $agent = $this->resolveAgentForServer($installation?->remoteServer);

        if ($agent !== null) {
            $resp = $this->agentClient->pushQuotas($agent, $payload);
            if (!empty($resp['success'])) {
                return [
                    'synced'  => true,
                    'channel' => 'remote_agent',
                    'message' => 'سهمیه در دیتابیس ذخیره شد و از طریق ایجنت سرور روی محیط سایت اعمال گردید.',
                ];
            }
        }

        try {
            $target = $this->targets->resolve($site);
            $envPath = rtrim($target->webRoot, '/') . '/.env';

            $target->driver->connect();
            try {
                $vars = [
                    'SITE_DISK_LIMIT_MB'      => (string) $payload['disk_limit_mb'],
                    'SITE_DISK_HARD_LIMIT_MB' => (string) ($payload['disk_hard_limit_mb'] ?? 0),
                    'SITE_CPU_CORES'          => (string) $payload['cpu_cores_limit'],
                    'SITE_RAM_LIMIT_MB'       => (string) $payload['ram_limit_mb'],
                    'SITE_DB_LIMIT_MB'        => (string) ($payload['db_limit_mb'] ?? 0),
                    'SITE_BANDWIDTH_LIMIT_GB' => (string) $payload['bandwidth_limit_gb'],
                ];

                foreach ($vars as $key => $value) {
                    $res = $target->driver->execute(RemoteEnvFile::set($envPath, $key, $value));
                    if ($res->failed() || str_contains((string) $res->stdout, RemoteEnvFile::SET_FAILED)) {
                        return [
                            'synced'  => false,
                            'channel' => 'ssh_driver',
                            'message' => 'در دیتابیس ثبت شد، اما اعمال روی فایل .env سایت ناموفق بود.',
                        ];
                    }
                }
            } finally {
                try {
                    $target->driver->disconnect();
                } catch (\Throwable) {
                }
            }

            return [
                'synced'  => true,
                'channel' => 'ssh_driver',
                'message' => 'سهمیه در دیتابیس ذخیره شد و مستقیماً در تنظیمات محیط سایت روی سرور اعمال گردید.',
            ];
        } catch (\Throwable $e) {
            Log::info('SiteResourceAgentService quota push skipped (remote unreachable or not installed)', [
                'site_id' => $site->id,
                'error'   => $e->getMessage(),
            ]);

            return [
                'synced'  => false,
                'channel' => 'database_only',
                'message' => 'در دیتابیس پلتفرم ذخیره شد (اتصال زنده به سرور/ایجنت در دسترس نبود: ' . $e->getMessage() . ').',
            ];
        }
    }

    /**
     * Execute a read-only scan across SAFE_CATEGORIES using find on the remote server.
     *
     * @return list<array<string, mixed>>
     */
    private function scanViaDriver($driver, string $webRoot): array
    {
        $items = [];
        $driver->connect();
        try {
            foreach (self::AUDIT_CATEGORIES as $category => $meta) {
                $minAge = max(0, (int) $meta['min_age_days']);
                foreach ($meta['dirs'] as $relDir) {
                    $absDir = rtrim($webRoot, '/') . '/' . $relDir;
                    $cmd = sprintf(
                        'test -d %1$s && find %1$s -type f -mtime +%2$d -printf "%%s\t%%T@\t%%p\n" 2>/dev/null | head -n 100 || true',
                        escapeshellarg($absDir),
                        $minAge
                    );
                    $res = $driver->execute($cmd);
                    if (!$res->succeeded() || trim((string) $res->stdout) === '') {
                        continue;
                    }

                    foreach (preg_split('/\r?\n/', trim((string) $res->stdout)) as $line) {
                        $parts = explode("\t", $line, 3);
                        if (count($parts) !== 3) {
                            continue;
                        }
                        $sizeBytes = max(0, (int) $parts[0]);
                        $mtime = (int) floor((float) $parts[1]);
                        $path = trim($parts[2]);
                        $items[] = [
                            'path'       => $path,
                            'size_bytes' => $sizeBytes,
                            'category'   => $category,
                            'mtime'      => $mtime > 0 ? date('Y-m-d H:i', $mtime) : null,
                        ];
                    }
                }
            }
        } finally {
            try {
                $driver->disconnect();
            } catch (\Throwable) {
            }
        }

        return $items;
    }

    /**
     * Filter and enrich raw scanned rows into safe UI-ready items.
     *
     * @param list<array<string, mixed>> $rawItems
     * @return list<array<string, mixed>>
     */
    private function sanitizeScannedItems(array $rawItems, string $webRoot): array
    {
        $root = rtrim($webRoot, '/');
        $seen = [];
        $clean = [];

        foreach ($rawItems as $raw) {
            $path = (string) ($raw['path'] ?? '');
            $category = (string) ($raw['category'] ?? 'temp');
            if (!isset(self::AUDIT_CATEGORIES[$category])) {
                $category = $this->inferCategory($path, $root);
            }

            if (isset($seen[$path]) || !$this->isSafeAuditPath($path, $root, $category)) {
                continue;
            }
            $seen[$path] = true;

            $sizeBytes = max(0, (int) ($raw['size_bytes'] ?? 0));
            $meta = self::AUDIT_CATEGORIES[$category] ?? self::AUDIT_CATEGORIES['temp'];

            $clean[] = [
                'id'             => substr(sha1($path), 0, 16),
                'path'           => $path,
                'relative_path'  => ltrim(substr($path, strlen($root)), '/'),
                'size_bytes'     => $sizeBytes,
                'size_human'     => SiteResourceUsage::formatBytes($sizeBytes),
                'category'       => $category,
                'category_label' => $meta['label'],
                'safety_level'   => $meta['safety_level'],
                'safety_label'   => $meta['safety_label'],
                'modified_at'    => $raw['mtime'] ?? null,
            ];
        }

        return $clean;
    }

    private function inferCategory(string $path, string $root): string
    {
        $rel = ltrim(substr($path, strlen($root)), '/');
        foreach (self::AUDIT_CATEGORIES as $key => $meta) {
            foreach ($meta['dirs'] as $dir) {
                if (str_starts_with($rel, $dir . '/')) {
                    return $key;
                }
            }
        }

        return 'temp';
    }

    private function resolveAgentForServer(?CustomerRemoteServer $remote, $agents = null, $infraServers = null): ?RemoteAgent
    {
        if ($remote === null || !Schema::hasTable('remote_agents')) {
            return null;
        }

        $agents ??= RemoteAgent::where('is_active', true)->get();
        if ($agents->isEmpty()) {
            return null;
        }

        $host = trim((string) $remote->host);
        if ($host !== '') {
            $byUrl = $agents->first(fn (RemoteAgent $a) => str_contains((string) $a->base_url, $host));
            if ($byUrl) {
                return $byUrl;
            }
        }

        $infraServers ??= Schema::hasTable('infra_servers') ? InfraServer::all() : collect();
        $matchedInfra = $infraServers->first(fn (InfraServer $s) => $s->ip_address === $host || $s->hostname === $host);
        if ($matchedInfra) {
            return $agents->firstWhere('server_id', $matchedInfra->id);
        }

        return null;
    }

    // ─── Full-Server Disk Audit & Safe Cleanup (Section 3) ───────────────────

    /**
     * Scan the entire deployment server via HMAC-signed RemoteAgent / deployment-system API
     * and cache a single-use approval token scoped to the authenticated admin user.
     *
     * @return array<string, mixed>
     */
    public function auditServerDisk(int $userId): array
    {
        $agent = $this->resolveServerDiskAgent();
        if ($agent === null) {
            return [
                'ok'      => false,
                'message' => 'ایجنت ممیزی دیسک سرور (RemoteAgent یا تنظیمات deployment-system) پیکربندی نشده است.',
            ];
        }

        $resp = $this->agentClient->auditServerDisk($agent);
        if (empty($resp['success']) || empty($resp['data']['ok'])) {
            return [
                'ok'      => false,
                'message' => $resp['data']['message'] ?? $resp['error'] ?? 'ارتباط با ایجنت ممیزی دیسک سرور برقرار نشد.',
            ];
        }

        $data = (array) $resp['data'];
        $rawCategories = (array) ($data['categories'] ?? []);

        $sanitizedCategories = [];
        $allowedPathsMap = [];
        $allowedCatKeys = [];
        $totalReclaimable = 0;

        foreach ($rawCategories as $cat) {
            $catKey = (string) ($cat['key'] ?? '');
            if (!in_array($catKey, self::SERVER_DISK_ALLOWED_CATEGORIES, true)) {
                continue;
            }

            $items = [];
            $catBytes = 0;
            $catFiles = 0;

            foreach ((array) ($cat['items'] ?? []) as $item) {
                $path = (string) ($item['path'] ?? '');
                if (!$this->isSafeServerAuditPath($path)) {
                    continue;
                }
                $size = max(0, (int) ($item['size_bytes'] ?? 0));
                $files = max(1, (int) ($item['file_count'] ?? 1));
                $items[] = [
                    'id'         => (string) ($item['id'] ?? substr(sha1($catKey . ':' . $path), 0, 16)),
                    'path'       => $path,
                    'size_bytes' => $size,
                    'size_human' => SiteResourceUsage::formatBytes($size),
                    'file_count' => $files,
                    'reason'     => (string) ($item['reason'] ?? ''),
                ];
                $allowedPathsMap[$path] = $catKey;
                $catBytes += $size;
                $catFiles += $files;
            }

            $allowedCatKeys[] = $catKey;
            $totalReclaimable += $catBytes;
            $sanitizedCategories[] = [
                'key'         => $catKey,
                'label'       => (string) ($cat['label'] ?? $catKey),
                'description' => (string) ($cat['description'] ?? ''),
                'safety'      => (string) ($cat['safety'] ?? 'safe'),
                'total_bytes' => $catBytes,
                'total_human' => SiteResourceUsage::formatBytes($catBytes),
                'file_count'  => $catFiles,
                'items'       => $items,
            ];
        }

        $disk = (array) ($data['disk'] ?? []);
        $diskFormatted = [
            'device'       => $disk['device'] ?? '/dev/vda1',
            'mount'        => $disk['mount'] ?? '/',
            'total_bytes'  => (int) ($disk['total_bytes'] ?? 0),
            'used_bytes'   => (int) ($disk['used_bytes'] ?? 0),
            'free_bytes'   => (int) ($disk['free_bytes'] ?? 0),
            'used_percent' => (float) ($disk['used_percent'] ?? 0),
            'total_human'  => SiteResourceUsage::formatBytes((int) ($disk['total_bytes'] ?? 0)),
            'used_human'   => SiteResourceUsage::formatBytes((int) ($disk['used_bytes'] ?? 0)),
            'free_human'   => SiteResourceUsage::formatBytes((int) ($disk['free_bytes'] ?? 0)),
        ];

        $jti = Str::random(24);
        $issuedAt = time();
        $expiresAt = $issuedAt + self::SERVER_DISK_AUDIT_TOKEN_TTL_SECONDS;

        $pathsMapForToken = [];
        foreach ($allowedPathsMap as $path => $catKey) {
            if (strlen($path) <= 200) {
                $pathsMapForToken[$path] = $catKey;
            }
        }

        $grant = [
            'jti'           => $jti,
            'user_id'       => $userId,
            'agent_id'      => $agent->exists ? $agent->id : null,
            'agent_url'     => $agent->base_url,
            'categories'    => $allowedCatKeys,
            'paths_map'     => $allowedPathsMap,
            'issued_at'     => $issuedAt,
            'expires_at'    => $expiresAt,
        ];

        $cacheStored = false;
        try {
            $cacheStored = Cache::put(
                self::SERVER_DISK_AUDIT_TOKEN_PREFIX . $jti,
                $grant,
                now()->addSeconds(self::SERVER_DISK_AUDIT_TOKEN_TTL_SECONDS)
            );
            if (!$cacheStored) {
                Log::warning('Server disk audit cache write returned false; relying on HMAC-signed token / session fallback.', [
                    'user_id' => $userId,
                    'jti'     => $jti,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Server disk audit cache write failed; relying on HMAC-signed token / session fallback.', [
                'user_id' => $userId,
                'jti'     => $jti,
                'error'   => $e->getMessage(),
            ]);
        }

        $tokenPayload = [
            'v'            => 1,
            'jti'          => $jti,
            'user_id'      => $userId,
            'agent_id'     => $agent->exists ? $agent->id : null,
            'categories'   => $allowedCatKeys,
            'paths_map'    => $pathsMapForToken,
            'iat'          => $issuedAt,
            'exp'          => $expiresAt,
        ];
        $token = $this->signServerDiskAuditToken($tokenPayload);

        return [
            'ok'                          => true,
            'audit_token'                 => $token,
            'audit_token_jti'             => $jti,
            'audit_token_expires_at'      => $expiresAt,
            'audit_grant'                 => $grant,
            'cache_stored'                => $cacheStored,
            'disk'                        => $diskFormatted,
            'categories'                  => $sanitizedCategories,
            'customer_packages_retention' => $data['customer_packages_retention'] ?? null,
            'total_reclaimable_bytes'     => $totalReclaimable,
            'total_reclaimable_human'     => SiteResourceUsage::formatBytes($totalReclaimable),
            'protected_notice'            => (string) ($data['protected_notice'] ?? 'فایل‌های هسته، دیتابیس‌ها، .env و رسانه‌های فعال محافظت شده‌اند.'),
            'audited_at'                  => (string) ($data['audited_at'] ?? now()->toIso8601String()),
        ];
    }

    /**
     * Execute server-wide cleanup ONLY for whitelisted categories/paths verified by a single-use audit token.
     *
     * @param list<string> $selectedCategories
     * @param list<string> $selectedPaths
     * @param array<string, mixed>|null $sessionGrant
     * @return array<string, mixed>
     */
    public function cleanupServerDisk(
        string $auditToken,
        array $selectedCategories,
        array $selectedPaths,
        int $userId,
        ?string $actorName = null,
        ?array $sessionGrant = null,
        bool $sessionConsumed = false
    ): array {
        $resolved = $this->resolveAndVerifyServerDiskAuditGrant(
            $auditToken,
            $userId,
            $sessionGrant,
            $sessionConsumed
        );

        if (empty($resolved['ok'])) {
            return $resolved;
        }

        $grant = (array) $resolved['grant'];
        $tokenKey = (string) $resolved['token_key'];
        $expiresAt = (int) ($grant['expires_at'] ?? (time() + self::SERVER_DISK_AUDIT_TOKEN_TTL_SECONDS));

        $safeCategories = array_values(array_intersect(
            $selectedCategories,
            (array) ($grant['categories'] ?? []),
            self::SERVER_DISK_ALLOWED_CATEGORIES
        ));

        $auditedPathsMap = (array) ($grant['paths_map'] ?? []);
        $hasPathsMap = array_key_exists('paths_map', $grant) && is_array($grant['paths_map']);
        $safePaths = [];
        foreach ($selectedPaths as $p) {
            if (!is_string($p) || !$this->isSafeServerAuditPath($p)) {
                continue;
            }
            if ($hasPathsMap && !isset($auditedPathsMap[$p])) {
                continue;
            }
            $safePaths[] = $p;
        }
        $safePaths = array_values(array_unique($safePaths));

        if ($safeCategories === [] && $safePaths === []) {
            return [
                'ok'         => false,
                'status'     => 422,
                'error_code' => 'NO_VALID_SELECTION',
                'message'    => 'هیچ دسته یا مسیر معتبر و مجازی برای پاک‌سازی انتخاب نشده است.',
            ];
        }

        $agent = !empty($grant['agent_id'])
            ? RemoteAgent::find($grant['agent_id'])
            : $this->resolveServerDiskAgent();

        if ($agent === null) {
            return [
                'ok'         => false,
                'status'     => 422,
                'error_code' => 'AGENT_NOT_FOUND',
                'message'    => 'ایجنت دیسک سرور یافت نشد.',
            ];
        }

        $this->consumeServerDiskAuditToken($tokenKey, $expiresAt);

        $protectedPaths = [];
        if (Schema::hasTable('customer_installation_packages')) {
            $protectedPaths = \App\Models\CustomerInstallationPackage::where('is_active', true)
                ->whereNotNull('local_path')
                ->pluck('local_path')
                ->filter(fn ($p) => is_string($p) && $p !== '')
                ->values()
                ->all();
        }

        $resp = $this->agentClient->cleanupServerDisk($agent, [
            'categories'      => $safeCategories,
            'paths'           => $safePaths,
            'protected_paths' => $protectedPaths,
            'actor'           => $actorName ?: ('admin#' . $userId),
        ]);

        if (empty($resp['success']) || empty($resp['data']['ok'])) {
            return [
                'ok'      => false,
                'status'  => 422,
                'message' => $resp['data']['message'] ?? $resp['error'] ?? 'پاک‌سازی دیسک سرور ناموفق بود.',
            ];
        }

        $data = (array) $resp['data'];
        $reclaimed = (int) ($data['reclaimed_bytes'] ?? 0);
        $deletedCount = (int) ($data['deleted_count'] ?? 0);
        $skippedPaths = array_values(array_filter((array) ($data['skipped_paths'] ?? []), 'is_string'));
        $skippedDetails = (array) ($data['skipped_details'] ?? []);
        $skippedCount = count($skippedPaths);
        $diskAfter = (array) ($data['disk_after'] ?? []);

        if ($deletedCount === 0 && $skippedCount > 0) {
            $detailMessages = [];
            foreach ($skippedPaths as $p) {
                $reason = $skippedDetails[$p] ?? 'Unknown reason';
                $detailMessages[] = "{$p}: {$reason}";
            }
            $details = $detailMessages ? "\n• " . implode("\n• ", $detailMessages) : '';

            return [
                'ok'              => false,
                'status'          => 422,
                'message'         => "هیچ فایلی حذف نشد؛ {$skippedCount} مورد انتخاب‌شده رد شدند. دلایل:\n{$details}",
                'deleted_count'   => 0,
                'skipped_count'   => $skippedCount,
                'skipped_paths'   => $skippedPaths,
                'skipped_details' => $skippedDetails,
                'disk_before'     => $data['disk_before'] ?? null,
                'disk_after'      => $diskAfter,
            ];
        }

        Cache::forget(\App\Services\DevOps\ServerMetricsCollector::CACHE_KEY);

        try {
            \App\Services\ActivityLogger::log(
                'infrastructure.server_disk_cleanup',
                "پاک‌سازی جامع دیسک سرور انجام شد ({$deletedCount} مورد، آزادسازی " . SiteResourceUsage::formatBytes($reclaimed) . ')',
                null,
                [
                    'categories'      => $safeCategories,
                    'paths_count'     => count($safePaths),
                    'deleted_count'   => $deletedCount,
                    'skipped_count'   => $skippedCount,
                    'reclaimed_bytes' => $reclaimed,
                    'disk_after'      => $diskAfter,
                ]
            );
        } catch (\Throwable) {
        }

        $message = "پاک‌سازی با موفقیت انجام شد: {$deletedCount} مورد حذف و " . SiteResourceUsage::formatBytes($reclaimed) . ' فضا آزاد گردید.';
        if ($skippedCount > 0) {
            $detailMessages = [];
            foreach ($skippedPaths as $p) {
                $reason = $skippedDetails[$p] ?? 'Unknown reason';
                $detailMessages[] = "{$p}: {$reason}";
            }
            $details = $detailMessages ? "\n• " . implode("\n• ", $detailMessages) : '';
            $message .= " ({$skippedCount} مورد محافظت‌شده/ردشده باقی ماند. دلایل:\n{$details})";
        }

        return [
            'ok'              => true,
            'status'          => 200,
            'message'         => $message,
            'deleted_count'   => $deletedCount,
            'skipped_count'   => $skippedCount,
            'skipped_paths'   => $skippedPaths,
            'skipped_details' => $skippedDetails,
            'reclaimed_bytes' => $reclaimed,
            'reclaimed_human' => SiteResourceUsage::formatBytes($reclaimed),
            'disk_before'     => $data['disk_before'] ?? null,
            'disk_after'      => array_merge($diskAfter, [
                'total_human' => SiteResourceUsage::formatBytes((int) ($diskAfter['total_bytes'] ?? 0)),
                'used_human'  => SiteResourceUsage::formatBytes((int) ($diskAfter['used_bytes'] ?? 0)),
                'free_human'  => SiteResourceUsage::formatBytes((int) ($diskAfter['free_bytes'] ?? 0)),
            ]),
        ];
    }

    public function isSafeServerAuditPath(string $path): bool
    {
        if ($path === '' || ($path[0] !== '/' && !preg_match('/^[A-Za-z]:[\/\\\\]/', $path)) || str_contains($path, '..') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
            return false;
        }

        $normalized = $this->normalizePath($path);
        $base = basename($normalized);
        if ($base === '.env' || str_starts_with($base, '.env.')) {
            return false;
        }

        $forbidden = [
            '/var/lib/mysql',
            '/var/lib/postgresql',
            '/var/www/saas-platform/app',
            '/var/www/saas-platform/storage/app/public',
            '/var/www/saas-platform/storage/app/private',
            '/var/www/customer-site/app',
            '/var/www/customer-site/storage',
            '/var/www/cust_site_',
            '/var/www/customer-site-shared',
            '/var/www/sandogh-current',
            '/var/www/sandogh-previous',
            '/var/www/deployment-system/service/app',
            '/var/www/deployment-system/persistent/database',
            'C:\\laragon\\www\\saas-platform\\app',
            'C:\\laragon\\www\\saas-platform\\storage\\app\\public',
            'C:\\laragon\\www\\saas-platform\\storage\\app\\private',
            'C:\\laragon\\www\\customer-site\\app',
            'C:\\laragon\\www\\customer-site\\storage',
            'C:\\laragon\\www\\deployment-system\\service\\app',
            'C:\\laragon\\www\\deployment-system\\persistent\\database',
        ];
        foreach ($forbidden as $prefix) {
            $normPrefix = $this->normalizePath($prefix);
            if ($normalized === $normPrefix || str_starts_with($normalized, $normPrefix . '/') || str_starts_with($normalized, $normPrefix . '\\')) {
                return false;
            }
        }

        $allowedRoots = [
            '/var/www/',
            '/var/log/',
            '/var/cache/',
            '/opt/deployment-agent/storage/logs/',
            '/root/',
            '/home/deployment-agent/',
            '/var/lib/nginx/body/',
            '/tmp/',
            '/var/tmp/',
            'C:\\laragon\\www\\',
            'C:\\laragon\\logs\\',
            'C:\\laragon\\tmp\\',
            'C:\\Windows\\Temp\\',
            'C:\\Users\\',
        ];
        foreach ($allowedRoots as $root) {
            $normRoot = $this->normalizePath($root);
            $normRoot = rtrim($normRoot, '/') . '/';
            if (str_starts_with($normalized, $normRoot)) {
                return true;
            }
        }

        $exactPaths = array_map(fn ($p) => $this->normalizePath($p), ['/var/cache/apt/archives', '/var/log/journal', '/root/.npm', '/root/.cache']);
        return in_array($normalized, $exactPaths, true);
    }

    private function resolveServerDiskAgent(): ?RemoteAgent
    {
        if (Schema::hasTable('remote_agents')) {
            $preferred = RemoteAgent::where('is_active', true)
                ->where('name', 'deployment-system-local')
                ->first();
            if ($preferred !== null) {
                return $preferred;
            }

            $any = RemoteAgent::where('is_active', true)->orderBy('id')->first();
            if ($any !== null) {
                return $any;
            }
        }

        $url = trim((string) config('services.deployment_disk_agent.url', ''));
        $secret = trim((string) config('services.deployment_disk_agent.secret', ''));
        if ($url !== '' && $secret !== '') {
            $virtual = new RemoteAgent([
                'name'        => 'deployment-system-local',
                'base_url'    => $url,
                'environment' => 'production',
                'is_active'   => true,
            ]);
            $virtual->secret_key = $secret;
            return $virtual;
        }

        return null;
    }

    /**
     * Extract the cache/session lookup key (JTI for signed sda1 tokens, or raw token for legacy).
     */
    public function extractServerDiskAuditTokenKey(string $auditToken): ?string
    {
        if (str_starts_with($auditToken, 'sda1.')) {
            $parts = explode('.', $auditToken);
            if (count($parts) !== 3) {
                return null;
            }
            $raw = $this->base64UrlDecode($parts[1]);
            if ($raw === null) {
                return null;
            }
            $payload = json_decode($raw, true);
            if (!is_array($payload) || empty($payload['jti']) || !is_string($payload['jti'])) {
                return null;
            }

            return $payload['jti'];
        }

        return $auditToken !== '' ? $auditToken : null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function signServerDiskAuditToken(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $encodedPayload = $this->base64UrlEncode($json === false ? '{}' : $json);
        $sig = hash_hmac('sha256', $encodedPayload, $this->serverDiskAuditSigningKey(), true);

        return 'sda1.' . $encodedPayload . '.' . $this->base64UrlEncode($sig);
    }

    /**
     * @param array<string, mixed>|null $sessionGrant
     * @return array<string, mixed>
     */
    private function resolveAndVerifyServerDiskAuditGrant(
        string $auditToken,
        int $userId,
        ?array $sessionGrant = null,
        bool $sessionConsumed = false
    ): array {
        $auditToken = trim($auditToken);
        if ($auditToken === '') {
            return $this->auditTokenError(
                'AUDIT_TOKEN_MISSING',
                'توکن ممیزی دیسک سرور ارسال نشده است. لطفاً مجدداً اسکن را اجرا کنید.'
            );
        }

        if (str_starts_with($auditToken, 'sda1.')) {
            $parts = explode('.', $auditToken);
            if (count($parts) !== 3) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_MALFORMED',
                    'فرمت توکن ممیزی دیسک سرور نامعتبر است. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            [, $encodedPayload, $encodedSig] = $parts;
            $actualSig = $this->base64UrlDecode($encodedSig);
            if ($actualSig === null) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_MALFORMED',
                    'فرمت امضای توکن ممیزی دیسک سرور نامعتبر است. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            $expectedSig = hash_hmac('sha256', $encodedPayload, $this->serverDiskAuditSigningKey(), true);
            if (!hash_equals($expectedSig, $actualSig)) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_INVALID_SIGNATURE',
                    'امضای توکن ممیزی دیسک سرور نامعتبر است. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            $rawPayload = $this->base64UrlDecode($encodedPayload);
            $payload = $rawPayload !== null ? json_decode($rawPayload, true) : null;
            if (!is_array($payload) || empty($payload['jti']) || !is_string($payload['jti'])) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_MALFORMED',
                    'محتوای توکن ممیزی دیسک سرور قابل خواندن نیست. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            $jti = $payload['jti'];

            if ((int) ($payload['user_id'] ?? 0) !== $userId) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_USER_MISMATCH',
                    'توکن ممیزی دیسک سرور متعلق به کاربر فعلی نیست. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            $expiresAt = (int) ($payload['exp'] ?? 0);
            if ($expiresAt <= 0 || time() > $expiresAt) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_EXPIRED',
                    'توکن ممیزی دیسک سرور منقضی شده است (بیش از ۱۵ دقیقه از زمان اسکن گذشته است). لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            if ($sessionConsumed || $this->isServerDiskAuditTokenConsumed($jti)) {
                return $this->auditTokenError(
                    'AUDIT_TOKEN_CONSUMED',
                    'این توکن ممیزی دیسک سرور قبلاً مصرف شده است. لطفاً مجدداً اسکن را اجرا کنید.'
                );
            }

            $grant = $this->readServerDiskAuditGrantFromCache($jti);
            if (!is_array($grant) && is_array($sessionGrant)) {
                $grant = $sessionGrant;
            }
            if (!is_array($grant)) {
                $grant = [
                    'jti'           => $jti,
                    'user_id'       => (int) $payload['user_id'],
                    'agent_id'      => $payload['agent_id'] ?? null,
                    'categories'    => array_values(array_filter((array) ($payload['categories'] ?? []), 'is_string')),
                    'paths_map'     => is_array($payload['paths_map'] ?? null) ? $payload['paths_map'] : [],
                    'issued_at'     => (int) ($payload['iat'] ?? time()),
                    'expires_at'    => $expiresAt,
                ];
            }

            return [
                'ok'        => true,
                'token_key' => $jti,
                'grant'     => $grant,
            ];
        }

        if ($sessionConsumed || $this->isServerDiskAuditTokenConsumed($auditToken)) {
            return $this->auditTokenError(
                'AUDIT_TOKEN_CONSUMED',
                'این توکن ممیزی دیسک سرور قبلاً مصرف شده است. لطفاً مجدداً اسکن را اجرا کنید.'
            );
        }

        $grant = $this->readServerDiskAuditGrantFromCache($auditToken);
        if (!is_array($grant) && is_array($sessionGrant)) {
            $grant = $sessionGrant;
        }

        if (!is_array($grant)) {
            return $this->auditTokenError(
                'AUDIT_TOKEN_NOT_FOUND',
                'توکن ممیزی دیسک سرور یافت نشد یا منقضی شده است. لطفاً مجدداً اسکن را اجرا کنید.'
            );
        }

        if ((int) ($grant['user_id'] ?? 0) !== $userId) {
            return $this->auditTokenError(
                'AUDIT_TOKEN_USER_MISMATCH',
                'توکن ممیزی دیسک سرور متعلق به کاربر فعلی نیست. لطفاً مجدداً اسکن را اجرا کنید.'
            );
        }

        $expiresAt = (int) ($grant['expires_at'] ?? 0);
        if ($expiresAt > 0 && time() > $expiresAt) {
            return $this->auditTokenError(
                'AUDIT_TOKEN_EXPIRED',
                'توکن ممیزی دیسک سرور منقضی شده است. لطفاً مجدداً اسکن را اجرا کنید.'
            );
        }

        return [
            'ok'        => true,
            'token_key' => $auditToken,
            'grant'     => $grant,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function auditTokenError(string $errorCode, string $message): array
    {
        return [
            'ok'              => false,
            'status'          => 422,
            'error_code'      => $errorCode,
            'requires_rescan' => true,
            'message'         => $message,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readServerDiskAuditGrantFromCache(string $tokenKey): ?array
    {
        try {
            $grant = Cache::get(self::SERVER_DISK_AUDIT_TOKEN_PREFIX . $tokenKey);

            return is_array($grant) ? $grant : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function isServerDiskAuditTokenConsumed(string $tokenKey): bool
    {
        try {
            return (bool) Cache::get(self::SERVER_DISK_AUDIT_CONSUMED_PREFIX . $tokenKey, false);
        } catch (\Throwable) {
            return false;
        }
    }

    private function consumeServerDiskAuditToken(string $tokenKey, int $expiresAt): void
    {
        $ttlSeconds = max(60, $expiresAt - time());
        try {
            Cache::forget(self::SERVER_DISK_AUDIT_TOKEN_PREFIX . $tokenKey);
            Cache::put(
                self::SERVER_DISK_AUDIT_CONSUMED_PREFIX . $tokenKey,
                true,
                now()->addSeconds($ttlSeconds)
            );
        } catch (\Throwable $e) {
            Log::warning('Failed to mark server disk audit token as consumed in cache.', [
                'token_key' => $tokenKey,
                'error'     => $e->getMessage(),
            ]);
        }
    }

    private function serverDiskAuditSigningKey(): string
    {
        $key = (string) config('app.key', '');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false && $decoded !== '') {
                $key = $decoded;
            }
        }

        return hash('sha256', 'server-disk-audit:' . ($key !== '' ? $key : __FILE__), true);
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        if ($data === '' || preg_match('/^[A-Za-z0-9_-]+$/', $data) !== 1) {
            return null;
        }
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', trim($path));
    }
}
