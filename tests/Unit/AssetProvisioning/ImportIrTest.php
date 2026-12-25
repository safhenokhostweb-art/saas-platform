<?php

namespace Tests\Unit\AssetProvisioning;

use App\Services\AssetProvisioning\HtmlTailwindToCanvasAdapter;
use SaaSPlatform\ThemeRuntime\Fidelity\FidelityPayload;
use SaaSPlatform\ThemeRuntime\Import\ImportDiagnostic;
use SaaSPlatform\ThemeRuntime\Import\ImportIr;
use SaaSPlatform\ThemeRuntime\Import\ImportNode;
use Tests\TestCase;

class ImportIrTest extends TestCase
{
    public function test_import_ir_is_versioned_and_round_trips_through_array(): void
    {
        $fidelity = new FidelityPayload(
            '<header class="brand">آکمه</header>',
            '.brand{color:red}',
            'console.log("ok")',
            '<header class="brand">آکمه</header>',
            '.brand{color:red}',
            '',
        );
        $child = new ImportNode(
            'a',
            ['href' => '/shop', 'class' => 'brand'],
            'فروشگاه',
            [],
            'header.brand',
            ['href' => '/shop'],
        );
        $root = new ImportNode('header', ['class' => 'brand'], 'آکمه فروشگاه', [$child], 'header.root');

        $ir = new ImportIr(
            $fidelity,
            [$root],
            ['kind' => 'header', 'detected_kind' => 'header', 'mode' => 'canonical'],
            ['header' => ['skin' => 'default']],
            ['theme_tokens' => ['colors' => [], 'fonts' => []], 'keyframes' => []],
            [
                ImportDiagnostic::info('import.info', 'پیام اطلاعاتی'),
                ImportDiagnostic::warning('header.nav_links', 'هیچ لینک منویی پیدا نشد.'),
                ImportDiagnostic::warning('header.nav_links', 'هیچ لینک منویی پیدا نشد.'),
            ],
            ['source' => 'html'],
        );

        $this->assertSame(ImportIr::VERSION, $ir->version);
        $this->assertSame('header', $ir->kind());
        $this->assertSame('canonical', $ir->mode());
        $this->assertSame('default', $ir->binding('header')['skin']);
        $this->assertSame('canonical', $ir->structureValue('mode'));
        $this->assertSame(['هیچ لینک منویی پیدا نشد.'], $ir->warningMessages());
        $this->assertSame('header.root', $ir->nodes[0]->role);
        $this->assertTrue($ir->nodes[0]->children[0]->hasClass('brand'));
        $this->assertSame('/shop', $ir->nodes[0]->children[0]->attribute('href'));

        $restored = ImportIr::fromArray($ir->toArray());
        $this->assertSame($ir->toArray(), $restored->toArray());
        $this->assertSame($ir->fidelity->html, $restored->fidelity->html);
        $this->assertSame($ir->fidelity->css, $restored->fidelity->css);
        $this->assertSame($ir->fidelity->js, $restored->fidelity->js);
        $this->assertSame($ir->nodes[0]->toArray(), $restored->nodes[0]->toArray());
        $this->assertSame($ir->diagnostics[1]->toArray(), $restored->diagnostics[1]->toArray());
    }

    public function test_extractor_emits_ir_and_region_adapters_never_mutate_fidelity_payload(): void
    {
        $adapter = app(HtmlTailwindToCanvasAdapter::class);
        $ir = $adapter->extractor()->extract([
            'kind' => 'header',
            'html' => '<header class="bg-slate-900 text-white"><a class="brand" href="/">آکمه</a><nav><ul><li><a href="/shop">فروشگاه</a></li></ul></nav></header>',
            'css' => '.brand { color: #fbbf24; }',
        ]);

        $this->assertInstanceOf(ImportIr::class, $ir);
        $this->assertSame(ImportIr::VERSION, $ir->version);
        $this->assertSame('header', $ir->kind());
        $this->assertNotSame([], $ir->nodes);
        $this->assertSame('header.root', $ir->nodes[0]->role);
        $this->assertArrayHasKey('fidelity', $ir->bindings);
        $this->assertArrayHasKey('theme_tokens', $ir->tokens);
        $this->assertStringContainsString('.brand', $ir->fidelity->css);

        // The IR owns a cleaned snapshot; the raw request array is untouched.
        $raw = [
            'kind' => 'header',
            'html' => '<header><a class="brand" href="/">آکمه</a><script>alert(1)</script></header>',
        ];
        $rawCopy = $raw;
        $irWithScript = $adapter->extractor()->extract($raw);
        $this->assertSame($rawCopy, $raw);
        $this->assertStringNotContainsString('alert(1)', $irWithScript->fidelity->html);
        $this->assertStringNotContainsString('<script', strtolower($irWithScript->fidelity->html));

        $before = $ir->toArray();
        $context = new \SaaSPlatform\ThemeRuntime\Import\Contract\ImportContext('header', 'header', 'both', 'canonical');
        $binding = $adapter->regionRegistry()->adapt($ir, $context);
        $this->assertNotNull($binding);
        $this->assertSame(['top_header' => 'imported', 'mobile_bottom_bar' => 'base_fallback'], $binding->partStatus);
        $this->assertSame($before, $ir->toArray());
        $this->assertSame($before['fidelity'], $ir->fidelity->toArray());
    }
}
