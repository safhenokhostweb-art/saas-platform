<?php

declare(strict_types=1);

use App\Services\AssetProvisioning\CustomerSiteHeaderSyncService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SLUG = 'header-hdr-shrkty-1';

    public function up(): void
    {
        if (! Schema::hasTable('canvas_header_presets')) {
            return;
        }

        $row = DB::table('canvas_header_presets')->where('slug', self::SLUG)->first();
        if (! $row) {
            return;
        }

        $sync = app(CustomerSiteHeaderSyncService::class);
        $blocks = json_decode((string) $row->blocks, true);
        if (! is_array($blocks) || ! isset($blocks[0]) || ! is_array($blocks[0])) {
            return;
        }

        // Prefer the clean two-part megamenu block from customer-site's active revision
        // if saas-platform was overwritten by an older raw snapshot.
        $canonicalBlock = $this->loadCanonicalBlockFromCustomerSiteActiveRevision() ?? $blocks[0];
        $canonicalBlock['props'] = $sync->sanitizeHeaderProps(
            self::SLUG,
            is_array($canonicalBlock['props'] ?? null) ? $canonicalBlock['props'] : []
        );

        DB::table('canvas_header_presets')
            ->where('slug', self::SLUG)
            ->update([
                'blocks' => json_encode([$canonicalBlock], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);

        $sync->syncToCustomerSite(self::SLUG, $canonicalBlock, true);
    }

    public function down(): void
    {
        // Idempotent alignment migration for هدر شرکتی 1.
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadCanonicalBlockFromCustomerSiteActiveRevision(): ?array
    {
        $envPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'customer-site' . DIRECTORY_SEPARATOR . '.env';
        if (! is_file($envPath)) {
            return null;
        }

        $env = [];
        foreach (file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $env[trim(substr($trimmed, 0, $pos))] = trim(substr($trimmed, $pos + 1), " \t\n\r\0\x0B\"'");
        }

        if (($env['DB_CONNECTION'] ?? 'mysql') !== 'mysql' || empty($env['DB_DATABASE'])) {
            return null;
        }

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                $env['DB_HOST'] ?? '127.0.0.1',
                $env['DB_PORT'] ?? '3306',
                $env['DB_DATABASE']
            );
            $pdo = new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
            $activeRevId = (int) ($pdo->query("SELECT value FROM settings WHERE `key` = 'active_theme_revision_id' LIMIT 1")->fetchColumn() ?: 0);
            if ($activeRevId <= 0) {
                return null;
            }
            $stmt = $pdo->prepare('SELECT theme_data FROM theme_instance_revisions WHERE id = ? LIMIT 1');
            $stmt->execute([$activeRevId]);
            $data = json_decode((string) $stmt->fetchColumn(), true);
            $block = $data['header_blocks'][0] ?? null;
            if (! is_array($block)) {
                return null;
            }
            $html = (string) ($block['props']['custom_html'] ?? '');
            if (($block['props']['_preset_slug'] ?? '') === self::SLUG && str_contains($html, 'corp-mega-featured')) {
                return $block;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
};
