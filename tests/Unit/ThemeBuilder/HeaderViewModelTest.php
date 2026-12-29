<?php

declare(strict_types=1);

namespace Tests\Unit\ThemeBuilder;

use Error;
use SaaSPlatform\ThemeRuntime\Header\HeaderConfigurationResolver;
use SaaSPlatform\ThemeRuntime\Header\HeaderStyleCatalog;
use SaaSPlatform\ThemeRuntime\Header\HeaderViewModel;
use Tests\TestCase;

final class HeaderViewModelTest extends TestCase
{
    public function test_accessors_return_normalized_sections_and_ownership(): void
    {
        $resolved = HeaderStyleCatalog::resolveConfiguration('corporate_v1', [
            'logo_text' => 'پارس نوین تست',
            'topbar_text' => 'پشتیبانی ۲۴ ساعته',
            'cta_text' => 'درخواست مشاوره',
            'style_config' => [
                'panel' => ['accent_color' => '#0d3470'],
            ],
        ]);

        /** @var HeaderViewModel $vm */
        $vm = $resolved['view_model'];

        $this->assertInstanceOf(HeaderViewModel::class, $vm);
        $this->assertSame('corporate_v1', $vm->styleId);
        $this->assertSame('nav_header', $vm->baseType);
        $this->assertSame(HeaderStyleCatalog::BASE_VERSION, $vm->baseVersion);
        $this->assertIsArray($vm->data());
        $this->assertSame('پارس نوین تست', $vm->brand()['name']);
        $this->assertSame('پشتیبانی ۲۴ ساعته', $vm->topbar()['text']);
        $this->assertIsArray($vm->navigation());
        $this->assertIsArray($vm->actions());
        $this->assertSame('پارس نوین تست', $vm->prop('logo_text'));
        $this->assertSame('fallback', $vm->prop('nonexistent_key', 'fallback'));
        $this->assertSame(HeaderConfigurationResolver::OWNER_CONTENT, $vm->ownership['logo_text']);
        $this->assertSame(HeaderConfigurationResolver::OWNER_STYLE, $vm->ownership['bg_color']);
    }

    public function test_empty_and_missing_sections_return_safe_arrays(): void
    {
        $vm = new HeaderViewModel(
            styleId: 'default',
            baseType: 'nav_header',
            baseVersion: '1.0.0',
            data: [],
            resolvedProps: [],
        );

        $this->assertSame([], $vm->data());
        $this->assertSame([], $vm->brand());
        $this->assertSame([], $vm->topbar());
        $this->assertSame([], $vm->navigation());
        $this->assertSame([], $vm->actions());
        $this->assertNull($vm->prop('anything'));
        $this->assertSame('default-val', $vm->prop('anything', 'default-val'));
        $this->assertSame([], $vm->ownership);
    }

    public function test_view_model_properties_are_readonly(): void
    {
        $vm = new HeaderViewModel(
            styleId: 'corporate_v1',
            baseType: 'nav_header',
            baseVersion: '1.0.0',
            data: [],
            resolvedProps: [],
        );

        $this->expectException(Error::class);
        $vm->styleId = 'mutated';
    }
}
