<?php

namespace Tests\Feature\CustomerInstallation;

use App\Models\CustomerInstallationPackage;
use App\Services\CustomerInstallation\CustomerPackageUpgradePipeline;
use App\Services\CustomerInstallation\CustomerReleasePackageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

class PackageSelfHealingFallbackTest extends TestCase
{
    use RefreshDatabase;

    private string $baseTmpDir;
    private string $packagesDir;
    private string $sourceDir;
    private string $artifactsDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseTmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pkg_heal_' . uniqid();
        $this->packagesDir = $this->baseTmpDir . DIRECTORY_SEPARATOR . 'install-packages';
        $this->sourceDir = $this->baseTmpDir . DIRECTORY_SEPARATOR . 'customer-site';
        $this->artifactsDir = $this->baseTmpDir . DIRECTORY_SEPARATOR . 'artifacts';

        File::makeDirectory($this->packagesDir, 0777, true, true);
        File::makeDirectory($this->sourceDir, 0777, true, true);
        File::makeDirectory($this->artifactsDir, 0777, true, true);

        config([
            'customer_installation.package.local_temp_path'           => $this->packagesDir,
            'customer_installation.package.customer_site_source_path' => $this->sourceDir,
            'customer_installation.package.deployment_artifacts_dir'  => $this->artifactsDir,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->baseTmpDir);
        parent::tearDown();
    }

    private function populateValidCustomerSiteSource(): void
    {
        File::put($this->sourceDir . DIRECTORY_SEPARATOR . 'artisan', "#!/usr/bin/env php\n" . str_repeat("// padding\n", 120));
        File::put($this->sourceDir . DIRECTORY_SEPARATOR . 'composer.json', '{"name":"safhenokhost/customer-site"}');
        File::makeDirectory($this->sourceDir . DIRECTORY_SEPARATOR . 'bootstrap', 0777, true, true);
        File::put($this->sourceDir . DIRECTORY_SEPARATOR . 'bootstrap' . DIRECTORY_SEPARATOR . 'app.php', "<?php\n" . str_repeat("// app\n", 120));

        $themeDir = $this->sourceDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Services' . DIRECTORY_SEPARATOR . 'ThemeCanvas';
        File::makeDirectory($themeDir, 0777, true, true);
        File::put($themeDir . DIRECTORY_SEPARATOR . 'ThemeInstanceRevisionService.php', "<?php\nclass ThemeInstanceRevisionService {}\n");
    }

    private function createArtifactZip(string $name = '632f7585.zip'): string
    {
        $zipPath = $this->artifactsDir . DIRECTORY_SEPARATOR . $name;
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('artisan', "#!/usr/bin/env php\n" . str_repeat("// artifact-artisan\n", 120));
        $zip->addFromString('composer.json', '{"name":"safhenokhost/customer-site"}');
        $zip->addFromString('bootstrap/app.php', "<?php\n" . str_repeat("// app\n", 120));
        $zip->addFromString('app/Services/ThemeCanvas/ThemeInstanceRevisionService.php', "<?php class ThemeInstanceRevisionService {}\n");
        $zip->close();

        return $zipPath;
    }

    public function test_missing_active_package_zip_is_self_healed_from_live_customer_site_directory(): void
    {
        $this->populateValidCustomerSiteSource();

        $missingPath = $this->packagesDir . DIRECTORY_SEPARATOR . 'customer-site-v1.1.30.zip';
        $pkg = CustomerInstallationPackage::create([
            'version'     => '1.1.30',
            'arvan_key'   => '',
            'local_path'  => $missingPath,
            'sha256'      => str_repeat('0', 64),
            'size_bytes'  => 100,
            'released_at' => now(),
            'is_active'   => true,
        ]);

        $this->assertFileDoesNotExist($missingPath);

        $pipeline = app(CustomerPackageUpgradePipeline::class);
        $resolvedPath = $pipeline->verifyLocalPackage($pkg);

        $this->assertSame($missingPath, $resolvedPath);
        $this->assertFileExists($missingPath);
        $this->assertGreaterThan(1024, filesize($missingPath));

        $pkg->refresh();
        $this->assertSame(hash_file('sha256', $missingPath), $pkg->sha256);
        $this->assertSame(filesize($missingPath), $pkg->size_bytes);
        $this->assertTrue((bool) $pkg->is_active);
    }

    public function test_missing_active_package_zip_falls_back_to_deployment_artifact_when_source_unavailable(): void
    {
        // Remove live source dir so Fallback 2 (deployment artifact ZIP) is exercised
        File::deleteDirectory($this->sourceDir);
        $artifactZip = $this->createArtifactZip('632f7585cbea8d3e031d7a5a477080e31e906c4c.zip');

        $missingPath = $this->packagesDir . DIRECTORY_SEPARATOR . 'customer-site-v1.1.30.zip';
        $pkg = CustomerInstallationPackage::create([
            'version'     => '1.1.30',
            'arvan_key'   => '',
            'local_path'  => $missingPath,
            'sha256'      => str_repeat('a', 64),
            'size_bytes'  => 100,
            'released_at' => now(),
            'is_active'   => true,
        ]);

        // Test through CustomerReleasePackageService::downloadLocally as well
        $releaseSvc = app(CustomerReleasePackageService::class);
        $tmpCopy = $releaseSvc->downloadLocally('1.1.30');

        $this->assertFileExists($missingPath);
        $this->assertFileExists($tmpCopy);
        $this->assertSame(hash_file('sha256', $artifactZip), hash_file('sha256', $missingPath));
        @unlink($tmpCopy);

        // And verifyLocalPackage accepts the self-healed file cleanly
        $verified = app(CustomerPackageUpgradePipeline::class)->verifyLocalPackage($pkg->fresh());
        $this->assertSame($missingPath, $verified);
    }

    public function test_throws_clear_exception_when_no_package_source_or_artifact_exists(): void
    {
        File::deleteDirectory($this->sourceDir);

        $missingPath = $this->packagesDir . DIRECTORY_SEPARATOR . 'customer-site-v1.1.99.zip';
        $pkg = CustomerInstallationPackage::create([
            'version'     => '1.1.99',
            'arvan_key'   => '',
            'local_path'  => $missingPath,
            'sha256'      => str_repeat('b', 64),
            'size_bytes'  => 100,
            'released_at' => now(),
            'is_active'   => true,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("فایل محلی پکیج فعال در مسیر '{$missingPath}' یافت نشد.");

        app(CustomerPackageUpgradePipeline::class)->verifyLocalPackage($pkg);
    }
}
