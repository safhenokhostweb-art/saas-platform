<?php

namespace Tests\Feature\Admin\Infrastructure;

use App\Models\Customer;
use App\Models\CustomerInstallation;
use App\Models\CustomerRemoteServer;
use App\Models\Infrastructure\InfraDatabaseServer;
use App\Models\Infrastructure\InfraDomain;
use App\Models\Infrastructure\InfraHosting;
use App\Models\Infrastructure\InfraServer;
use App\Models\Infrastructure\InfraStorageProvider;
use App\Models\RemoteAgent;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Site;
use App\Models\SiteResourceLimit;
use App\Models\TenantPruneAuditLog;
use App\Models\User;
use App\Services\Infrastructure\InfrastructureSyncService;
use App\Services\Infrastructure\SiteResourceAgentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InfrastructureOverhaulTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $user = User::create([
            'name'      => 'مدیر کل تست',
            'mobile'    => '0912' . random_int(1000000, 9999999),
            'password'  => Hash::make('password'),
            'is_admin'  => true,
            'is_active' => true,
        ]);
        if ($role = Role::where('slug', Role::SUPER_ADMIN)->first()) {
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    private function makeSite(string $domain = 'shop-test.ir'): Site
    {
        $customer = Customer::create([
            'name'   => 'مشتری نمونه',
            'mobile' => '0912' . random_int(1000000, 9999999),
            'status' => 'active',
        ]);

        return Site::create([
            'customer_id' => $customer->id,
            'title'       => 'سایت ' . $domain,
            'domain'      => $domain,
            'is_active'   => true,
        ]);
    }

    public function test_band1_five_resource_sections_load_and_support_put_updates(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        // Overview loads cleanly without fatal JS/Alpine errors
        $this->get(route('admin.infrastructure.overview'))
            ->assertOk()
            ->assertSee('data-testid="infra-tabs-root"', false)
            ->assertSee('window.infraResourceCrud', false)
            ->assertSee('منابع سایت‌ها و پاک‌سازی');

        // All 5 tabs render via X-Infra-Tab without duplicating infra-tabs-root shell
        foreach (['servers', 'domains', 'hosting', 'storage', 'databases'] as $resource) {
            $resp = $this->withHeaders(['X-Infra-Tab' => '1', 'Accept' => 'application/json'])
                ->get(route("admin.infrastructure.{$resource}.index"))
                ->assertOk()
                ->assertJsonStructure(['html', 'head', 'scripts', 'view']);

            $this->assertStringNotContainsString('data-testid="infra-tabs-root"', $resp->json('html'));
        }
        $this->flushHeaders();

        // 1. Server create + edit + PUT update (with unchecked boolean)
        $server = InfraServer::create([
            'name'        => 'سرور اصلی ۱',
            'ip_address'  => '87.107.12.81',
            'environment' => 'production',
            'status'      => 'online',
            'cpu_cores'   => 8,
            'ram_gb'      => 16,
            'disk_gb'     => 250,
            'is_active'   => true,
        ]);
        $this->getJson(route('admin.infrastructure.servers.edit', $server))
            ->assertOk()
            ->assertJsonPath('item.id', $server->id);

        $this->putJson(route('admin.infrastructure.servers.update', $server), [
            'name'        => 'سرور اصلی ۱ ویرایش‌شده',
            'ip_address'  => '87.107.12.81',
            'environment' => 'production',
            'status'      => 'maintenance',
            'cpu_cores'   => 12,
            'ram_gb'      => 32,
            'disk_gb'     => 500,
            'is_active'   => false,
        ])->assertOk()->assertJsonPath('ok', true);

        $server->refresh();
        $this->assertSame('سرور اصلی ۱ ویرایش‌شده', $server->name);
        $this->assertSame(12, (int) $server->cpu_cores);
        $this->assertFalse((bool) $server->is_active);

        // 2. Domain PUT update (including Jalali expiry + unchecked SSL toggle)
        $domain = InfraDomain::create([
            'domain'      => 'example-infra.ir',
            'type'        => 'tenant',
            'ssl_enabled' => true,
            'ssl_status'  => 'valid',
            'status'      => 'active',
        ]);
        $this->putJson(route('admin.infrastructure.domains.update', $domain), [
            'domain'             => 'example-infra.ir',
            'type'               => 'platform',
            'server_id'          => $server->id,
            'registrar'          => 'NIC.ir',
            'expires_at'         => '1406/05/10',
            'ssl_enabled'        => false,
            'ssl_status'         => 'unknown',
            'dns_provider'       => 'ArvanCloud',
            'status'             => 'active',
            'redirects_to_https' => false,
        ])->assertOk()->assertJsonPath('ok', true);

        $domain->refresh();
        $this->assertSame('platform', $domain->type);
        $this->assertFalse((bool) $domain->ssl_enabled);
        $this->assertNotNull($domain->expires_at);

        // 3. Hosting PUT update
        $hosting = InfraHosting::create([
            'name'        => 'هاستینگ پارس‌پک',
            'provider'    => 'Parspack',
            'environment' => 'production',
            'status'      => 'active',
        ]);
        $this->putJson(route('admin.infrastructure.hosting.update', $hosting), [
            'name'              => 'هاستینگ آپدیت‌شده',
            'server_id'         => $server->id,
            'provider'          => 'ArvanCloud',
            'plan'              => 'Enterprise',
            'environment'       => 'staging',
            'disk_gb_allocated' => 120,
            'status'            => 'suspended',
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('Enterprise', $hosting->fresh()->plan);

        // 4. Storage PUT update
        $storage = InfraStorageProvider::create([
            'name'        => 'باکت رسانه',
            'driver'      => 's3',
            'purpose'     => 'tenant-uploads',
            'capacity_gb' => 100,
            'status'      => 'active',
            'is_active'   => true,
        ]);
        $this->putJson(route('admin.infrastructure.storage.update', $storage), [
            'name'        => 'باکت رسانه جدید',
            'driver'      => 'minio',
            'purpose'     => 'backup',
            'capacity_gb' => 500,
            'used_gb'     => 120,
            'status'      => 'active',
            'is_active'   => false,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(500, (int) $storage->fresh()->capacity_gb);
        $this->assertFalse((bool) $storage->fresh()->is_active);

        // 5. Database PUT update
        $db = InfraDatabaseServer::create([
            'name'        => 'کلاستر MySQL',
            'engine'      => 'mysql',
            'environment' => 'production',
            'status'      => 'online',
            'is_active'   => true,
        ]);
        $this->putJson(route('admin.infrastructure.databases.update', $db), [
            'name'                => 'کلاستر MySQL اصلی',
            'server_id'           => $server->id,
            'engine'              => 'pgsql',
            'version'             => '16.2',
            'host'                => '127.0.0.1',
            'port'                => 5432,
            'environment'         => 'production',
            'size_mb'             => 2048,
            'status'              => 'online',
            'replication_enabled' => true,
            'replication_role'    => 'primary',
            'is_active'           => true,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('pgsql', $db->fresh()->engine);
        $this->assertTrue((bool) $db->fresh()->replication_enabled);
    }

    public function test_band2_styled_pages_and_customer_deployment_auth_center_separation(): void
    {
        $this->actingAs($this->superAdmin());

        $this->get(route('admin.infrastructure.sms'))->assertOk()->assertSee('آمار ارسال پیامک');
        $this->get(route('admin.infrastructure.monitoring.index'))->assertOk()->assertSee('مرکز سلامت');
        $this->get(route('admin.infrastructure.remote-agents.index'))->assertOk()->assertSee('Remote Agent');

        // Customer Deployment must NOT mirror Authentication Center
        $depHtml = $this->get(route('admin.infrastructure.customer-deployment.dashboard'))
            ->assertOk()
            ->assertSee('استقرار مشتریان')
            ->getContent();
        $this->assertStringNotContainsString('تولید توکن جدید پلتفرم', $depHtml);

        // Independent Authentication Center
        $authHtml = $this->get(route('admin.infrastructure.auth-center.index'))
            ->assertOk()
            ->assertSee('مرکز احراز هویت')
            ->assertSee('صدور توکن API پلتفرم')
            ->getContent();
        $this->assertStringNotContainsString('وضعیت استقرار سایت‌های مشتریان', $authHtml);

        // Create & revoke Sanctum token
        $this->post(route('admin.infrastructure.auth-center.platform-tokens.store'), [
            'name'         => 'ci-agent-token',
            'expires_days' => 30,
        ])->assertRedirect();

        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'ci-agent-token']);

        // Rotate RemoteAgent key + save Auth settings
        $agent = RemoteAgent::create([
            'name'        => 'edge-node-1',
            'base_url'    => 'https://87.107.12.81:9443',
            'secret_key'  => 'initial-secret-value-123456',
            'environment' => 'production',
            'is_active'   => true,
        ]);

        $this->post(route('admin.infrastructure.auth-center.agent-keys.rotate', $agent))
            ->assertRedirect();
        $this->assertNotSame('initial-secret-value-123456', $agent->fresh()->getDecryptedSecret());

        $this->post(route('admin.infrastructure.auth-center.settings.update'), [
            'auth_session_lifetime_minutes'   => 90,
            'auth_max_login_attempts'         => 7,
            'auth_api_token_ttl_days'         => 180,
            'auth_agent_hmac_window_sec'      => 300,
            'auth_require_captcha_on_login'   => '1',
        ])->assertRedirect();

        $this->assertSame('90', Setting::get('auth_session_lifetime_minutes'));
    }

    public function test_band3_arvan_dns_uses_env_fallback_and_manages_domains_and_records(): void
    {
        $this->actingAs($this->superAdmin());
        config(['services.arvancloud.api_key' => 'Apikey test-env-arvan-token']);

        $force401 = false;
        Http::fake(function (\Illuminate\Http\Client\Request $req) use (&$force401) {
            if ($force401) {
                return Http::response(['message' => 'Unauthenticated'], 401);
            }
            $url = $req->url();
            $method = strtoupper($req->method());

            if ($method === 'GET' && str_ends_with($url, '/domains')) {
                return Http::response([
                    'data' => [
                        ['domain' => 'safhenokhost.ir', 'status' => 'active', 'plan_level' => 1],
                    ],
                ], 200);
            }

            if ($method === 'GET' && str_contains($url, '/domains/safhenokhost.ir/dns-records')) {
                return Http::response([
                    'data' => [
                        [
                            'id'    => 'rec-1',
                            'type'  => 'a',
                            'name'  => '@',
                            'value' => ['ip' => '87.107.12.81'],
                            'ttl'   => 120,
                            'cloud' => true,
                        ],
                    ],
                ], 200);
            }

            if ($method === 'POST' && str_ends_with($url, '/domains/safhenokhost.ir/dns-records')) {
                return Http::response([
                    'data' => ['id' => 'rec-new', 'type' => 'txt', 'name' => '_verify', 'value' => ['text' => 'ok'], 'ttl' => 120, 'cloud' => false],
                ], 201);
            }

            if ($method === 'PUT' && str_ends_with($url, '/domains/safhenokhost.ir/dns-records/rec-1')) {
                return Http::response([
                    'data' => ['id' => 'rec-1', 'type' => 'a', 'name' => '@', 'value' => ['ip' => '1.2.3.4'], 'ttl' => 300, 'cloud' => false],
                ], 200);
            }

            if ($method === 'DELETE' && str_ends_with($url, '/domains/safhenokhost.ir/dns-records/rec-1')) {
                return Http::response([], 200);
            }

            return Http::response(['message' => 'Unexpected request: ' . $method . ' ' . $url], 422);
        });

        $this->getJson(route('admin.infrastructure.dns-provider.domains'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('domains.0.domain', 'safhenokhost.ir');

        $this->getJson(route('admin.infrastructure.dns-provider.records', ['domain' => 'safhenokhost.ir']))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('records.0.type', 'A')
            ->assertJsonPath('records.0.cloud', true);

        $this->postJson(route('admin.infrastructure.dns-provider.records.store'), [
            'domain' => 'safhenokhost.ir',
            'type'   => 'TXT',
            'name'   => '_verify',
            'value'  => 'ok',
            'ttl'    => 120,
            'cloud'  => false,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->putJson(route('admin.infrastructure.dns-provider.records.update', ['recordId' => 'rec-1']), [
            'domain' => 'safhenokhost.ir',
            'type'   => 'A',
            'name'   => '@',
            'value'  => '1.2.3.4',
            'ttl'    => 300,
            'cloud'  => false,
        ])->assertOk()->assertJsonPath('ok', true);

        $this->deleteJson(route('admin.infrastructure.dns-provider.records.destroy', ['recordId' => 'rec-1']) . '?domain=safhenokhost.ir')
            ->assertOk()
            ->assertJsonPath('ok', true);

        // Unauthorized token error transparency
        $force401 = true;
        $this->getJson(route('admin.infrastructure.dns-provider.domains'))
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_band4_realtime_sync_on_site_ssl_and_live_snapshot(): void
    {
        $this->actingAs($this->superAdmin());

        $site = $this->makeSite('live-sync.ir');

        // SiteObserver automatically synced into infra_domains
        $this->assertDatabaseHas('infra_domains', [
            'domain'  => 'live-sync.ir',
            'site_id' => $site->id,
            'status'  => 'active',
        ]);

        // SSL sync updates InfraDomain live
        app(InfrastructureSyncService::class)->syncSslStatus(
            site: $site,
            domain: 'live-sync.ir',
            sslEnabled: true,
            sslProvider: "Let's Encrypt",
            sslExpiresAt: now()->addDays(60),
            sslStatus: 'valid'
        );

        $this->assertDatabaseHas('infra_domains', [
            'domain'      => 'live-sync.ir',
            'ssl_enabled' => 1,
            'ssl_status'  => 'valid',
        ]);

        // Remote server sync updates InfraServer
        $remote = CustomerRemoteServer::create([
            'label'            => 'Node-87',
            'type'             => 'ssh',
            'host'             => '87.107.12.81',
            'port'             => 9011,
            'username'         => 'root',
            'auth_method'      => 'key',
            'last_test_result' => 'success',
        ]);
        app(InfrastructureSyncService::class)->syncRemoteServer($remote);
        $this->assertDatabaseHas('infra_servers', [
            'ip_address' => '87.107.12.81',
            'status'     => 'online',
        ]);

        // Live snapshot endpoint returns non-blocking telemetry JSON
        $this->getJson(route('admin.infrastructure.live-snapshot'))
            ->assertOk()
            ->assertJsonStructure([
                'metrics'  => ['cpu_percent', 'ram_percent', 'disk_percent', 'collected_at'],
                'counters' => ['servers', 'online_servers', 'domains', 'ssl_valid'],
                'agents',
                'site_health',
            ]);
    }

    public function test_band5_per_site_quotas_and_agent_audit_and_safe_cleanup(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        $site = $this->makeSite('safhenokhost.ir');
        $remote = CustomerRemoteServer::create([
            'label'       => 'Main Edge Node',
            'type'        => 'ssh',
            'host'        => '87.107.12.81',
            'port'        => 9011,
            'username'    => 'root',
            'auth_method' => 'key',
            'path'        => '/var/www/safhenokhost.ir',
        ]);
        CustomerInstallation::create([
            'site_id'          => $site->id,
            'remote_server_id' => $remote->id,
            'customer_email'   => 'owner@safhenokhost.ir',
            'customer_company' => 'safhenokhost',
            'customer_domain'  => 'safhenokhost.ir',
            'status'           => 'complete',
        ]);

        $agent = RemoteAgent::create([
            'name'        => 'agent-87',
            'base_url'    => 'https://87.107.12.81:9443',
            'secret_key'  => 'super-secret-hmac-key',
            'environment' => 'production',
            'is_active'   => true,
        ]);

        $this->get(route('admin.infrastructure.site-resources.index'))
            ->assertOk()
            ->assertSee('safhenokhost.ir')
            ->assertSee('ممیزی فایل‌های بلااستفاده');

        Http::fake([
            'https://87.107.12.81:9443/agent/site-quotas' => Http::response(['ok' => true], 200),
            'https://87.107.12.81:9443/agent/site-audit' => Http::response([
                'items' => [
                    // Safe items that SHOULD appear:
                    ['path' => '/var/www/safhenokhost.ir/storage/app/temp/chunk_1.tmp', 'size_bytes' => 5242880, 'category' => 'temp'],
                    ['path' => '/var/www/safhenokhost.ir/storage/logs/laravel-old.log', 'size_bytes' => 10485760, 'category' => 'old_logs'],
                    // Dangerous / protected items that MUST BE FILTERED OUT automatically:
                    ['path' => '/var/www/safhenokhost.ir/.env', 'size_bytes' => 2048, 'category' => 'temp'],
                    ['path' => '/var/www/safhenokhost.ir/app/Models/User.php', 'size_bytes' => 4096, 'category' => 'temp'],
                    ['path' => '/var/www/safhenokhost.ir/storage/app/public/logo.png', 'size_bytes' => 90000, 'category' => 'temp'],
                    ['path' => '/var/www/safhenokhost.ir/storage/app/temp/../../.env', 'size_bytes' => 1024, 'category' => 'temp'],
                ],
            ], 200),
            'https://87.107.12.81:9443/agent/site-cleanup' => Http::response([
                'deleted_count'   => 1,
                'reclaimed_bytes' => 5242880,
            ], 200),
        ]);

        // 1. Update Quotas (DB + RemoteAgent HMAC push)
        $this->putJson(route('admin.infrastructure.site-resources.quotas.update', $site), [
            'disk_limit_mb'      => 8192,
            'disk_hard_limit_mb' => 10240,
            'cpu_cores_limit'    => 2.5,
            'ram_limit_mb'       => 2048,
            'db_limit_mb'        => 1024,
            'bandwidth_limit_gb' => 100,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('agent_synced', true)
            ->assertJsonPath('agent_channel', 'remote_agent');

        $limit = SiteResourceLimit::where('site_id', $site->id)->first();
        $this->assertNotNull($limit);
        $this->assertSame(8192 * 1048576, (int) $limit->disk_soft_limit_bytes);
        $this->assertSame(1024 * 1048576, (int) $limit->db_limit_bytes);
        $this->assertSame(2048 * 1048576, (int) $limit->memory_limit_bytes);

        // 2. Audit Unused Files via Agent -> filters protected files out
        $auditResp = $this->postJson(route('admin.infrastructure.site-resources.audit-files', $site))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('source', 'remote_agent')
            ->assertJsonCount(2, 'items');

        $items = $auditResp->json('items');
        $auditToken = $auditResp->json('audit_token');
        $returnedPaths = array_column($items, 'path');
        $this->assertNotContains('/var/www/safhenokhost.ir/.env', $returnedPaths);
        $this->assertNotContains('/var/www/safhenokhost.ir/app/Models/User.php', $returnedPaths);
        $this->assertNotContains('/var/www/safhenokhost.ir/storage/app/public/logo.png', $returnedPaths);

        // Pick only the temp file for approved cleanup
        $tempItem = collect($items)->firstWhere('category', 'temp');
        $this->assertNotNull($tempItem);

        // 3. Cleanup Approved Files
        $this->postJson(route('admin.infrastructure.site-resources.cleanup-files', $site), [
            'audit_token'  => $auditToken,
            'selected_ids' => [$tempItem['id']],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('reclaimed_bytes', 5242880);

        $this->assertDatabaseHas('tenant_prune_audit_logs', [
            'site_id'         => $site->id,
            'profile'         => 'agent_cleanup',
            'status'          => TenantPruneAuditLog::STATUS_COMPLETED,
            'reclaimed_bytes' => 5242880,
        ]);

        // 4. Single-use token replay MUST be rejected
        $this->postJson(route('admin.infrastructure.site-resources.cleanup-files', $site), [
            'audit_token'  => $auditToken,
            'selected_ids' => [$tempItem['id']],
        ])->assertStatus(422);

        // 5. Path guard direct boundary unit assertions
        $agentService = app(SiteResourceAgentService::class);
        $this->assertTrue($agentService->isSafeAuditPath('/var/www/site/storage/app/temp/old.tmp', '/var/www/site', 'temp'));
        $this->assertFalse($agentService->isSafeAuditPath('/var/www/site/.env', '/var/www/site', 'temp'));
        $this->assertFalse($agentService->isSafeAuditPath('/var/www/site/vendor/autoload.php', '/var/www/site', 'temp'));
        $this->assertFalse($agentService->isSafeAuditPath('/var/www/site/public/index.php', '/var/www/site', 'temp'));
        $this->assertFalse($agentService->isSafeAuditPath('/var/www/site/storage/app/backups/data.sqlite', '/var/www/site', 'abandoned_backups'));
    }

    public function test_section1_modal_edit_buttons_have_no_navigation_links_and_global_alpine_tree_init(): void
    {
        $this->actingAs($this->superAdmin());

        InfraServer::create(['name' => 'SRV-1', 'environment' => 'production', 'status' => 'online', 'is_active' => true]);
        InfraDomain::create(['domain' => 'modal-test.ir', 'type' => 'tenant', 'ssl_status' => 'valid', 'status' => 'active']);
        InfraHosting::create(['name' => 'HOST-1', 'provider' => 'P', 'environment' => 'production', 'status' => 'active']);
        InfraStorageProvider::create(['name' => 'STR-1', 'driver' => 'local', 'purpose' => 'primary', 'status' => 'active', 'is_active' => true]);
        InfraDatabaseServer::create(['name' => 'DB-1', 'engine' => 'mysql', 'environment' => 'production', 'status' => 'online', 'is_active' => true]);

        // Overview + layout globally register Alpine.data('infraResourceCrud') and re-init AJAX trees cleanly
        $this->get(route('admin.infrastructure.overview'))
            ->assertOk()
            ->assertSee("window.Alpine.data('infraResourceCrud'", false)
            ->assertSee('Alpine.destroyTree(panel)', false)
            ->assertSee('Alpine.initTree(panel)', false)
            ->assertSee('if (e.defaultPrevented) return;', false)
            ->assertSee("method: isEdit ? 'PUT' : 'POST'", false)
            ->assertSee('data-testid="server-disk-audit-panel"', false);

        foreach (['servers', 'domains', 'hosting', 'storage', 'databases'] as $resource) {
            $resp = $this->withHeaders(['X-Infra-Tab' => '1', 'Accept' => 'application/json'])
                ->get(route("admin.infrastructure.{$resource}.index"))
                ->assertOk();

            $html = $resp->json('html');
            $this->assertStringContainsString('@click.prevent.stop="openCreate()"', $html);
            $this->assertStringContainsString('@click.prevent.stop="openEdit(', $html);
            $this->assertStringContainsString('type="button"', $html);
            $this->assertStringNotContainsString("/admin/infrastructure/{$resource}/create", $html);
            $this->assertDoesNotMatchRegularExpression("/href=[\"'][^\"']*\/{$resource}\/\d+\/edit[\"']/", $html);
        }
        $this->flushHeaders();
    }

    public function test_section3_server_disk_audit_and_cleanup_with_hmac_and_path_protection(): void
    {
        $this->actingAs($this->superAdmin());

        RemoteAgent::create([
            'name'        => 'deployment-system-local',
            'base_url'    => 'http://127.0.0.1:8180/api',
            'secret_key'  => 'server-disk-hmac-test-secret-0123456789abcdef',
            'environment' => 'production',
            'is_active'   => true,
        ]);

        Http::fake([
            'http://127.0.0.1:8180/api/agent/server-disk-audit' => Http::response([
                'ok' => true,
                'disk' => [
                    'device'       => '/dev/vda1',
                    'mount'        => '/',
                    'total_bytes'  => 31591518208,
                    'used_bytes'   => 24000000000,
                    'free_bytes'   => 7591518208,
                    'used_percent' => 76.0,
                ],
                'categories' => [
                    [
                        'key'         => 'deploy_artifacts_releases',
                        'label'       => 'آرشیوها و ریلیزهای قدیمی استقرار',
                        'description' => 'نسخه‌های قدیمی استقرار',
                        'safety'      => 'safe',
                        'items'       => [
                            ['path' => '/var/www/saas-platform.backup-20261201-old', 'size_bytes' => 1717986918, 'file_count' => 120, 'reason' => 'بک‌آپ قدیمی'],
                            // Protected entries that MUST be dropped by saas-platform filter
                            ['path' => '/var/lib/mysql/ibdata1', 'size_bytes' => 500000000, 'file_count' => 1, 'reason' => 'bad'],
                            ['path' => '/var/www/saas-platform/.env', 'size_bytes' => 2048, 'file_count' => 1, 'reason' => 'bad'],
                            ['path' => '/var/www/saas-platform/storage/app/public/logo.png', 'size_bytes' => 9000, 'file_count' => 1, 'reason' => 'bad'],
                        ],
                    ],
                    [
                        'key'         => 'system_webserver_logs',
                        'label'       => 'لاگ‌های سیستم و وب‌سرور',
                        'description' => 'لاگ‌های چرخیده و ژورنال',
                        'safety'      => 'safe',
                        'items'       => [
                            ['path' => '/var/log/syslog.1', 'size_bytes' => 52428800, 'file_count' => 1, 'reason' => 'لاگ چرخیده'],
                        ],
                    ],
                ],
                'protected_notice' => 'هسته و دیتابیس محافظت شده‌اند.',
            ], 200),
            'http://127.0.0.1:8180/api/agent/server-disk-cleanup' => Http::response([
                'ok'              => true,
                'deleted_count'   => 121,
                'reclaimed_bytes' => 1770415718,
                'disk_before'     => ['total_bytes' => 31591518208, 'used_bytes' => 24000000000, 'free_bytes' => 7591518208, 'used_percent' => 76.0],
                'disk_after'      => ['total_bytes' => 31591518208, 'used_bytes' => 22229584282, 'free_bytes' => 9361933926, 'used_percent' => 70.4],
            ], 200),
        ]);

        // 1. Audit returns sanitized categories without protected paths
        $auditResp = $this->postJson(route('admin.infrastructure.server-disk-audit'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('categories.0.key', 'deploy_artifacts_releases')
            ->assertJsonCount(1, 'categories.0.items');

        $token = $auditResp->json('audit_token');
        $this->assertNotEmpty($token);

        // 2. Empty selection rejected
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token'         => $token,
            'selected_categories' => [],
            'selected_paths'      => [],
        ])->assertStatus(422);

        // Token was consumed on pull — get fresh token
        $auditResp2 = $this->postJson(route('admin.infrastructure.server-disk-audit'))->assertOk();
        $token2 = $auditResp2->json('audit_token');

        // 3. Valid cleanup executes via HMAC agent, logs ActivityLog, updates disk_after
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token'         => $token2,
            'selected_categories' => ['deploy_artifacts_releases', 'system_webserver_logs'],
            'selected_paths'      => ['/var/log/syslog.1', '/var/lib/mysql/ibdata1'],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_count', 121)
            ->assertJsonPath('disk_after.used_percent', 70.4);

        Http::assertSent(fn (\Illuminate\Http\Client\Request $req) =>
            str_contains($req->url(), '/agent/server-disk-cleanup')
            && $req->hasHeader('X-Agent-Timestamp')
            && $req->hasHeader('X-Agent-Signature')
            && !in_array('/var/lib/mysql/ibdata1', $req['paths'] ?? [], true)
        );

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'infrastructure.server_disk_cleanup',
        ]);

        // 4. Replay of consumed audit token rejected
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token'         => $token2,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertStatus(422);

        // 5. Boundary safety checks
        $service = app(SiteResourceAgentService::class);
        $this->assertTrue($service->isSafeServerAuditPath('/var/log/syslog.1'));
        $this->assertTrue($service->isSafeServerAuditPath('/var/www/saas-platform.backup-old'));
        $this->assertFalse($service->isSafeServerAuditPath('/var/lib/mysql/saas_platform/users.ibd'));
        $this->assertFalse($service->isSafeServerAuditPath('/var/www/saas-platform/.env'));
        $this->assertFalse($service->isSafeServerAuditPath('/var/www/saas-platform/storage/app/public/img.png'));
        $this->assertFalse($service->isSafeServerAuditPath('/var/log/../../etc/passwd'));
    }

    public function test_server_disk_cleanup_reports_skipped_paths_and_retention_status(): void
    {
        $this->actingAs($this->superAdmin());

        RemoteAgent::create([
            'name'        => 'deployment-system-local',
            'base_url'    => 'http://127.0.0.1:8180/api',
            'secret_key'  => 'server-disk-hmac-test-secret-0123456789abcdef',
            'environment' => 'production',
            'is_active'   => true,
        ]);

        Http::fake([
            'http://127.0.0.1:8180/api/agent/server-disk-audit' => Http::response([
                'ok' => true,
                'disk' => ['device' => '/dev/vda1', 'mount' => '/', 'total_bytes' => 1000, 'used_bytes' => 500, 'free_bytes' => 500, 'used_percent' => 50.0],
                'categories' => [
                    [
                        'key' => 'deploy_artifacts_releases',
                        'label' => 'آرشیوها و ریلیزهای قدیمی استقرار',
                        'safety' => 'safe',
                        'items' => [
                            ['path' => '/var/www/saas-platform.backup-20261201-old', 'size_bytes' => 1024, 'file_count' => 1, 'reason' => 'old'],
                        ],
                    ],
                ],
                'customer_packages_retention' => [
                    'keep_count' => 5,
                    'total_packages' => 6,
                    'kept_count' => 5,
                    'protected_count' => 0,
                    'prunable_count' => 1,
                ],
            ], 200),
            'http://127.0.0.1:8180/api/agent/server-disk-cleanup' => Http::response([
                'ok' => true,
                'deleted_count' => 0,
                'reclaimed_bytes' => 0,
                'skipped_paths' => ['/var/www/saas-platform.backup-20261201-old'],
                'disk_before' => ['total_bytes' => 1000, 'used_bytes' => 500, 'free_bytes' => 500, 'used_percent' => 50.0],
                'disk_after' => ['total_bytes' => 1000, 'used_bytes' => 500, 'free_bytes' => 500, 'used_percent' => 50.0],
            ], 200),
        ]);

        $audit = $this->postJson(route('admin.infrastructure.server-disk-audit'))
            ->assertOk()
            ->assertJsonPath('customer_packages_retention.keep_count', 5)
            ->assertJsonPath('customer_packages_retention.prunable_count', 1);

        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $audit->json('audit_token'),
            'selected_categories' => ['deploy_artifacts_releases'],
        ])->assertStatus(422)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('skipped_count', 1);

        $this->get(route('admin.infrastructure.overview'))
            ->assertOk()
            ->assertSee('await this.runServerDiskAudit(true)', false)
            ->assertSee('runServerDiskAudit(preserveNotice = false)', false);
    }

    public function test_server_disk_audit_token_survives_cache_flush_and_reports_precise_errors(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);

        RemoteAgent::create([
            'name'        => 'deployment-system-local',
            'base_url'    => 'http://127.0.0.1:8180/api',
            'secret_key'  => 'server-disk-hmac-test-secret-0123456789abcdef',
            'environment' => 'production',
            'is_active'   => true,
        ]);

        Http::fake([
            'http://127.0.0.1:8180/api/agent/server-disk-audit' => Http::response([
                'ok' => true,
                'disk' => ['device' => '/dev/vda1', 'mount' => '/', 'total_bytes' => 1000, 'used_bytes' => 500, 'free_bytes' => 500, 'used_percent' => 50.0],
                'categories' => [
                    [
                        'key' => 'system_webserver_logs',
                        'label' => 'لاگ‌های سیستم',
                        'safety' => 'safe',
                        'items' => [
                            ['path' => '/var/log/syslog.1', 'size_bytes' => 2048, 'file_count' => 1, 'reason' => 'rotated'],
                        ],
                    ],
                ],
            ], 200),
            'http://127.0.0.1:8180/api/agent/server-disk-cleanup' => Http::response([
                'ok' => true,
                'deleted_count' => 1,
                'reclaimed_bytes' => 2048,
                'disk_before' => ['total_bytes' => 1000, 'used_bytes' => 500, 'free_bytes' => 500, 'used_percent' => 50.0],
                'disk_after' => ['total_bytes' => 1000, 'used_bytes' => 498, 'free_bytes' => 502, 'used_percent' => 49.8],
            ], 200),
        ]);

        $auditResp = $this->postJson(route('admin.infrastructure.server-disk-audit'))->assertOk();
        $token = $auditResp->json('audit_token');
        $this->assertIsString($token);
        $this->assertStringStartsWith('sda1.', $token);

        // Empty selection must NOT consume the token
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $token,
            'selected_categories' => [],
            'selected_paths' => [],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'NO_VALID_SELECTION');

        // Simulate complete cache loss / eviction / unwritable cache store
        \Illuminate\Support\Facades\Cache::flush();

        // Token still succeeds via HMAC + session fallback
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $token,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('deleted_count', 1);

        // Replay of consumed token returns precise AUDIT_TOKEN_CONSUMED error
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $token,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'AUDIT_TOKEN_CONSUMED')
            ->assertJsonPath('requires_rescan', true);

        // Tampered signature returns AUDIT_TOKEN_INVALID_SIGNATURE
        $parts = explode('.', $token);
        $tamperedSig = substr($parts[2], 0, -2) . ($parts[2][-1] === 'A' ? 'BB' : 'AA');
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $parts[0] . '.' . $parts[1] . '.' . $tamperedSig,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'AUDIT_TOKEN_INVALID_SIGNATURE');

        // Different user attempting to use token returns AUDIT_TOKEN_USER_MISMATCH
        $auditResp2 = $this->postJson(route('admin.infrastructure.server-disk-audit'))->assertOk();
        $token2 = $auditResp2->json('audit_token');

        $otherAdmin = $this->superAdmin();
        $this->actingAs($otherAdmin);
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $token2,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'AUDIT_TOKEN_USER_MISMATCH');

        // Expired token returns AUDIT_TOKEN_EXPIRED
        $this->actingAs($admin);
        $service = app(SiteResourceAgentService::class);
        $ref = new \ReflectionMethod($service, 'signServerDiskAuditToken');
        $ref->setAccessible(true);
        $expiredToken = $ref->invoke($service, [
            'v' => 1,
            'jti' => \Illuminate\Support\Str::random(24),
            'user_id' => $admin->id,
            'agent_id' => null,
            'categories' => ['system_webserver_logs'],
            'iat' => time() - 1200,
            'exp' => time() - 60,
        ]);
        $this->postJson(route('admin.infrastructure.server-disk-cleanup'), [
            'audit_token' => $expiredToken,
            'selected_categories' => ['system_webserver_logs'],
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'AUDIT_TOKEN_EXPIRED')
            ->assertJsonPath('requires_rescan', true);
    }

    public function test_customer_package_five_retention_policy_and_onboarding_status(): void
    {
        $this->actingAs($this->superAdmin());

        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pkg_ret_test_' . uniqid();
        @mkdir($tempDir, 0777, true);
        config(['customer_installation.package.local_temp_path' => $tempDir]);

        try {
            $versions = ['1.1.10', '1.1.11', '1.1.12', '1.1.13', '1.1.14', '1.1.15', '1.1.16'];
            $paths = [];
            foreach ($versions as $idx => $ver) {
                $path = $tempDir . DIRECTORY_SEPARATOR . "customer-site-v{$ver}.zip";
                file_put_contents($path, str_repeat((string) $idx, 128));
                $paths[$ver] = $path;

                \App\Models\CustomerInstallationPackage::create([
                    'version' => $ver,
                    'arvan_key' => '',
                    'local_path' => $path,
                    'sha256' => hash('sha256', $ver),
                    'size_bytes' => 128,
                    'released_at' => now()->subDays(10 - $idx),
                    'is_active' => $ver === '1.1.10',
                    'release_notes' => "v{$ver}",
                ]);
            }

            $sync = app(\App\Services\CustomerInstallation\CustomerPackageSyncService::class);
            $result = $sync->pruneOldPackages(5);

            $this->assertSame(5, $result['keep_count']);
            $this->assertSame(1, $result['pruned']);
            $this->assertFileDoesNotExist($paths['1.1.11']);
            $this->assertFileExists($paths['1.1.10']); // Active package protected
            foreach (['1.1.12', '1.1.13', '1.1.14', '1.1.15', '1.1.16'] as $keptVer) {
                $this->assertFileExists($paths[$keptVer]);
            }

            $this->get(route('admin.onboarding.create', ['tab' => 'fleet-updates']))
                ->assertOk()
                ->assertSee('وضعیت قانون نگهداری بسته‌های آپدیت مشتری');
        } finally {
            foreach (glob($tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tempDir);
        }
    }
}
