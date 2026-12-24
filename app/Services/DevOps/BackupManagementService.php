<?php

namespace App\Services\DevOps;

use Illuminate\Support\Facades\Storage;

class BackupManagementService
{
    public function allowedRoots(): array
    {
        $roots = [
            storage_path('backups'),
            storage_path('app/backups'),
            base_path('storage/backups'),
        ];

        $extra = (array) config('resource_governance.backup_roots', []);
        foreach ($extra as $r) {
            if (is_string($r) && $r !== '') {
                $roots[] = $r;
            }
        }

        $normalized = [];
        foreach ($roots as $root) {
            $real = realpath($root);
            if ($real !== false && is_dir($real)) {
                $normalized[] = rtrim($real, DIRECTORY_SEPARATOR);
            }
        }

        return array_values(array_unique($normalized));
    }

    public function safePath(string $path): ?string
    {
        $real = realpath($path);
        if ($real === false) {
            return null;
        }
        $real = rtrim($real, DIRECTORY_SEPARATOR);

        foreach ($this->allowedRoots() as $root) {
            if ($real === $root) {
                return $real;
            }
            if (str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
                return $real;
            }
        }
        return null;
    }

    public function listBackups(): array
    {
        $items = [];
        foreach ($this->allowedRoots() as $root) {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                $path = $file->getRealPath();
                if ($path === false) {
                    continue;
                }
                $items[] = [
                    'id'         => md5($path),
                    'name'       => $file->getBasename(),
                    'path'       => $path,
                    'size'       => (int) $file->getSize(),
                    'size_human' => $this->humanBytes((int) $file->getSize()),
                    'modified'   => date('c', $file->getMTime()),
                    'type'       => $this->guessType($path),
                ];
            }
        }

        usort($items, fn ($a, $b) => strcmp($b['modified'], $a['modified']));

        return $items;
    }

    public function deleteOne(string $path): array
    {
        $safe = $this->safePath($path);
        if ($safe === null) {
            return ['ok' => false, 'error' => 'path_not_allowed', 'freed' => 0];
        }
        if (!is_file($safe)) {
            return ['ok' => false, 'error' => 'not_a_file', 'freed' => 0];
        }
        $size = (int) filesize($safe);
        if (!@unlink($safe)) {
            return ['ok' => false, 'error' => 'delete_failed', 'freed' => 0];
        }
        return ['ok' => true, 'error' => null, 'freed' => $size];
    }

    public function deleteMany(array $paths): array
    {
        $deleted = 0;
        $freed = 0;
        $errors = [];
        foreach ($paths as $p) {
            $r = $this->deleteOne((string) $p);
            if ($r['ok']) {
                $deleted++;
                $freed += $r['freed'];
            } else {
                $errors[] = $p . ': ' . ($r['error'] ?? 'unknown');
            }
        }
        return ['deleted' => $deleted, 'freed' => $freed, 'errors' => $errors];
    }

    public function retentionCleanup(int $keep, bool $dryRun = true): array
    {
        $keep = max(1, $keep);
        $items = $this->listBackups();

        $groups = [];
        foreach ($items as $it) {
            $dir = dirname($it['path']);
            $groups[$dir][] = $it;
        }

        $candidates = [];
        $bytes = 0;
        foreach ($groups as $groupItems) {
            usort($groupItems, fn ($a, $b) => strcmp($b['modified'], $a['modified']));
            $toRemove = array_slice($groupItems, $keep);
            foreach ($toRemove as $it) {
                $candidates[] = $it['path'];
                $bytes += $it['size'];
            }
        }

        $result = [
            'candidate_count' => count($candidates),
            'candidate_bytes' => $bytes,
            'candidate_human' => $this->humanBytes($bytes),
            'candidates'      => $candidates,
            'dry_run'         => $dryRun,
        ];

        if (!$dryRun && count($candidates) > 0) {
            $r = $this->deleteMany($candidates);
            $result['deleted'] = $r['deleted'];
            $result['freed'] = $r['freed'];
            $result['freed_human'] = $this->humanBytes($r['freed']);
            $result['errors'] = $r['errors'];
        }

        return $result;
    }

    protected function guessType(string $path): string
    {
        $lower = strtolower($path);
        if (str_contains($lower, 'rollback')) {
            return 'rollback';
        }
        if (str_contains($lower, 'cust_site')) {
            return 'customer_site';
        }
        if (str_contains($lower, 'customer-site')) {
            return 'customer_site';
        }
        if (str_contains($lower, 'update')) {
            return 'update';
        }
        return 'platform';
    }

    protected function humanBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        $units = ['KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $value = $bytes / 1024;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            $i++;
        }
        return round($value, 2) . ' ' . $units[$i];
    }
}