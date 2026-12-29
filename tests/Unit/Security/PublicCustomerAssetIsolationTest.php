<?php

declare(strict_types=1);

namespace Tests\Unit\Security;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Guard test preventing customer-specific assets from re-entering SaaS
 * public directories or active runtime source files.
 */
final class PublicCustomerAssetIsolationTest extends TestCase
{
    private const FORBIDDEN_FILENAME = 'arsin-energy-campus.jpg';
    private const FORBIDDEN_PUBLIC_TOKENS = ['arsin'];

    private function projectRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    public function test_arsin_campus_image_does_not_exist_in_public_directory(): void
    {
        $path = $this->projectRoot() . '/public/images/corporate/' . self::FORBIDDEN_FILENAME;
        $this->assertFileDoesNotExist(
            $path,
            'Customer-specific asset arsin-energy-campus.jpg must not exist in saas-platform/public/.'
        );
    }

    public function test_no_customer_specific_filenames_exist_under_public(): void
    {
        $publicDir = $this->projectRoot() . '/public';
        $this->assertDirectoryExists($publicDir);

        $matches = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($publicDir));
        /** @var SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $name = strtolower($file->getFilename());
            foreach (self::FORBIDDEN_PUBLIC_TOKENS as $token) {
                if (str_contains($name, $token)) {
                    $matches[] = $file->getPathname();
                }
            }
        }

        $this->assertSame(
            [],
            $matches,
            'Customer-specific files must not be stored under saas-platform/public/: ' . implode(', ', $matches)
        );
    }

    public function test_no_active_runtime_file_references_arsin_campus_image(): void
    {
        $root = $this->projectRoot();
        $scanDirs = [
            $root . '/app',
            $root . '/config',
            $root . '/resources',
            $root . '/packages/saas-platform/modules/theme-runtime/src',
            $root . '/packages/saas-platform/modules/theme-runtime/resources',
        ];
        $allowedExt = ['php', 'js', 'mjs', 'css', 'json'];
        $hits = [];

        foreach ($scanDirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
            /** @var SplFileInfo $file */
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                if (!in_array(strtolower($file->getExtension()), $allowedExt, true)) {
                    continue;
                }
                $contents = @file_get_contents($file->getPathname());
                if ($contents !== false && str_contains($contents, self::FORBIDDEN_FILENAME)) {
                    $hits[] = $file->getPathname();
                }
            }
        }

        $this->assertSame(
            [],
            $hits,
            'Active runtime files must not reference ' . self::FORBIDDEN_FILENAME . ': ' . implode(', ', $hits)
        );
    }

    public function test_neutral_fixture_filenames_are_allowed(): void
    {
        $neutral = ['banner.jpg', 'logo-test.png', 'office-hero.webp', 'team-collaboration.webp'];
        foreach ($neutral as $name) {
            $blocked = false;
            foreach (self::FORBIDDEN_PUBLIC_TOKENS as $token) {
                if (str_contains(strtolower($name), $token)) {
                    $blocked = true;
                }
            }
            $this->assertFalse($blocked, "Neutral asset name '{$name}' must not be rejected by guard tokens.");
        }
    }
}
