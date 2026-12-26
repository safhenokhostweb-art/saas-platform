<?php

declare(strict_types=1);

namespace App\Services\AssetProvisioning;

use PDO;
use Throwable;

/**
 * Keeps customer-site's active canvas header records (canvas_draft_data,
 * active_canvas_theme_data, and active theme_instance_revisions) aligned
 * when a header preset is applied from SaaS Live Asset Studio.
 */
final class CustomerSiteHeaderSyncService
{
    /** @var list<string> */
    private const HEADER_1_EXTRA_KEYS = [
        'prism_avatar_text',
        'prism_accent_color',
        'prism_surface_color',
        'prism_line_color',
        'prism_blur',
        'prism_panel_transition_ms',
    ];

    /**
     * Strip stray preset-isolated keys & extra variable lists for header-hdr-shrkty-1.
     *
     * @param  array<string, mixed>  $props
     * @return array<string, mixed>
     */
    public function sanitizeHeaderProps(string $slug, array $props): array
    {
        if ($slug !== 'header-hdr-shrkty-1') {
            return $props;
        }

        foreach (self::HEADER_1_EXTRA_KEYS as $key) {
            unset($props[$key]);
        }

        $props['custom_css_vars'] = [];
        $props['_preset_slug'] = 'header-hdr-shrkty-1';

        return $props;
    }

    /**
     * Patch header_blocks inside a decoded theme payload array.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $block
     */
    public function patchPayloadHeader(array &$payload, array $block, string $slug, bool $forceReplaceActive = false): bool
    {
        $blockId = (string) ($block['id'] ?? '');
        $headerBlocks = isset($payload['header_blocks']) && is_array($payload['header_blocks'])
            ? $payload['header_blocks']
            : [];

        $matched = false;
        foreach ($headerBlocks as $idx => $existing) {
            if (! is_array($existing)) {
                continue;
            }
            $existingId = (string) ($existing['id'] ?? '');
            $existingSlug = (string) ($existing['props']['_preset_slug'] ?? '');
            if ($existingSlug === $slug || ($blockId !== '' && $existingId === $blockId)) {
                $headerBlocks[$idx] = $block;
                $matched = true;
            }
        }

        if (! $matched && $forceReplaceActive) {
            $headerBlocks = [$block];
            $matched = true;
        }

        if ($matched) {
            $payload['header_blocks'] = array_values($headerBlocks);
        }

        return $matched;
    }

    /**
     * Sync an updated header block into the local sibling customer-site database.
     * Skipped automatically under automated tests to keep tests isolated.
     *
     * @param  array<string, mixed>  $block
     * @return array{updated_settings: list<string>, updated_revisions: list<int>}
     */
    public function syncToCustomerSite(string $slug, array $block, bool $forceReplaceActive = false): array
    {
        $report = [
            'updated_settings' => [],
            'updated_revisions' => [],
        ];

        if (app()->runningUnitTests() || app()->environment('testing')) {
            return $report;
        }

        $pdo = $this->connectCustomerSitePdo();
        if (! $pdo instanceof PDO) {
            return $report;
        }

        $nowStr = now()->toDateTimeString();

        // 1) settings: canvas_draft_data & active_canvas_theme_data
        foreach (['canvas_draft_data', 'active_canvas_theme_data'] as $settingKey) {
            $stmt = $pdo->prepare('SELECT value FROM settings WHERE `key` = ? LIMIT 1');
            $stmt->execute([$settingKey]);
            $raw = $stmt->fetchColumn();
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                continue;
            }
            if ($this->patchPayloadHeader($data, $block, $slug, $forceReplaceActive)) {
                $upd = $pdo->prepare('UPDATE settings SET value = ?, updated_at = ? WHERE `key` = ?');
                $upd->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $nowStr,
                    $settingKey,
                ]);
                $report['updated_settings'][] = $settingKey;
            }
        }

        // 2) Active revision pointed to by settings.active_theme_revision_id
        $revisionIds = [];
        $activeRevId = (int) ($pdo->query("SELECT value FROM settings WHERE `key` = 'active_theme_revision_id' LIMIT 1")->fetchColumn() ?: 0);
        if ($activeRevId > 0) {
            $revisionIds[] = $activeRevId;
        }

        // 3) Any active revision referenced by site_themes
        try {
            foreach ($pdo->query('SELECT active_revision_id FROM site_themes WHERE is_active = 1 AND active_revision_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $rid) {
                $ridInt = (int) $rid;
                if ($ridInt > 0 && ! in_array($ridInt, $revisionIds, true)) {
                    $revisionIds[] = $ridInt;
                }
            }
        } catch (Throwable) {
            // Optional table guard.
        }

        // 4) Update target revisions
        foreach ($revisionIds as $revId) {
            $stmt = $pdo->prepare('SELECT theme_data FROM theme_instance_revisions WHERE id = ? LIMIT 1');
            $stmt->execute([$revId]);
            $raw = $stmt->fetchColumn();
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $data = json_decode($raw, true);
            if (! is_array($data)) {
                continue;
            }
            $shouldForce = $forceReplaceActive && $revId === $activeRevId;
            if ($this->patchPayloadHeader($data, $block, $slug, $shouldForce)) {
                $upd = $pdo->prepare('UPDATE theme_instance_revisions SET theme_data = ? WHERE id = ?');
                $upd->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $revId,
                ]);
                $report['updated_revisions'][] = $revId;
            }
        }

        return $report;
    }

    private function connectCustomerSitePdo(): ?PDO
    {
        $envPath = dirname(base_path()) . DIRECTORY_SEPARATOR . 'customer-site' . DIRECTORY_SEPARATOR . '.env';
        if (! is_file($envPath)) {
            return null;
        }

        $env = [];
        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1), " \t\n\r\0\x0B\"'");
            $env[$k] = $v;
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

            return new PDO($dsn, $env['DB_USERNAME'] ?? 'root', $env['DB_PASSWORD'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        } catch (Throwable) {
            return null;
        }
    }
}
