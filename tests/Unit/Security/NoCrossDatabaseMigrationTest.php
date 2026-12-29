<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Regression guard preventing SaaS database migrations from reading or
 * writing directly to the sibling `customer_site` / `customer-site`
 * database via hardcoded schema names, named connections, sibling `.env`
 * discovery, raw PDO connections, or cross-DB sync calls.
 */
final class NoCrossDatabaseMigrationTest extends TestCase
{
    public function test_no_saas_migration_targets_customer_site_database(): void
    {
        $migrationsDir = dirname(__DIR__, 3) . '/database/migrations';
        $this->assertDirectoryExists($migrationsDir);

        $patterns = [
            '/`?customer_site`?\s*\.\s*`?[a-z0-9_]+`?/i',
            '/SCHEMA_NAME\s*=\s*[\'"]customer_site[\'"]/i',
            '/DB::connection\s*\(\s*[\'"]customer_site[\'"]\s*\)/i',
            '/[\'"]customer-site[\'"]\s*\.\s*DIRECTORY_SEPARATOR\s*\.\s*[\'"]\.env[\'"]/i',
            '/customer-site[\/\\\\]\.env/i',
            '/\bnew\s+\\\\?PDO\s*\(/i',
            '/\bsyncToCustomerSite\s*\(/i',
        ];

        $violations = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($migrationsDir));
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content, $m)) {
                    $violations[] = $file->getFilename() . ': ' . $m[0];
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            'SaaS migrations must never access external/customer-site databases directly: ' . implode(' | ', $violations)
        );
    }
}
