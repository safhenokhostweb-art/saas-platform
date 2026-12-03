<?php

declare(strict_types=1);

namespace App\Services\ThemeBuilder;

use App\Models\Theme;
use App\Models\ThemeRevision;
use App\Services\AssetProvisioning\SiteAssetEntitlementService;
use Illuminate\Support\Facades\Auth;
use SaaSPlatform\ThemeRuntime\Access\AssetAccessGate;
use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostCapabilities;
use SaaSPlatform\ThemeRuntime\Canvas\CanvasHostContract;

/**
 * Platform (SaaS Admin) host adapter for the unified Canvas editor surface.
 */
final class SaasThemeCanvasHost implements CanvasHostContract
{
    public function __construct(
        private readonly ThemeBuilderService $themeBuilder,
        private readonly ThemeChangeRecorder $themeChanges,
        private readonly SiteAssetEntitlementService $entitlements,
    ) {}

    public function loadDocument(array $context = []): array
    {
        $theme = $this->resolveTheme($context);
        $scope = $this->assetScope(['theme' => $theme]);

        return [
            'theme' => $theme,
            'pages' => $theme->getPageList(),
            'header_blocks' => $theme->header_blocks ?? [],
            'footer_blocks' => $theme->footer_blocks ?? [],
            'global_styles' => $theme->global_styles ?? [],
            'capabilities' => $this->capabilities(),
            'asset_scope' => $scope,
        ];
    }

    public function saveDocument(array $payload, array $context = []): array
    {
        $theme = $this->resolveTheme($context);
        $beforeTheme = $theme->replicate();
        $target = (string) ($payload['target'] ?? 'page');
        $blocks = is_array($payload['blocks'] ?? null) ? $payload['blocks'] : [];

        if ($target === 'header') {
            $theme = $this->themeBuilder->updateTheme($theme, ['header_blocks' => $blocks]);
        } elseif ($target === 'footer') {
            $theme = $this->themeBuilder->updateTheme($theme, ['footer_blocks' => $blocks]);
        } elseif ($target === 'global_styles' && is_array($payload['styles'] ?? null)) {
            $theme = $this->themeBuilder->patchGlobalStyles($theme, $payload['styles']);
        } else {
            $pages = $theme->pages ?? $theme->getPageList();
            $pageKey = (string) ($payload['page_key'] ?? 'home');
            if (isset($pages[$pageKey])) {
                $pages[$pageKey]['blocks'] = $blocks;
                $theme = $this->themeBuilder->updateTheme($theme, ['pages' => $pages]);
            }
        }

        $changeSet = $this->themeChanges->record($beforeTheme, $theme, Auth::id(), $target);

        return [
            'ok' => true,
            'theme' => $theme,
            'change_set' => $changeSet,
        ];
    }

    public function publishDocument(array $payload = [], array $context = []): array
    {
        $theme = $this->resolveTheme($context);
        $notes = isset($payload['notes']) ? (string) $payload['notes'] : null;
        $release = $this->themeBuilder->publish($theme, Auth::id(), $notes);

        return [
            'ok' => true,
            'theme' => $theme->fresh(),
            'release' => $release,
        ];
    }

    public function listRevisions(array $context = []): array
    {
        $theme = $this->resolveTheme($context);

        return ThemeRevision::query()
            ->where('theme_id', $theme->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get(['id', 'version', 'label', 'created_at'])
            ->map(static fn (ThemeRevision $rev): array => [
                'id' => $rev->id,
                'version' => $rev->version,
                'label' => $rev->label,
                'created_at' => optional($rev->created_at)->toIso8601String(),
            ])
            ->all();
    }

    public function capabilities(): array
    {
        return CanvasHostCapabilities::platform();
    }

    public function assetScope(array $context = []): array
    {
        $theme = $context['theme'] ?? null;
        $siteEntitlements = $theme instanceof Theme
            ? $this->entitlements->forTheme($theme)
            : null;
        $unlockedScopes = AssetAccessGate::unlockedThemeScopes($siteEntitlements);

        return [
            'entitlements' => $siteEntitlements,
            'unlocked_scopes' => $unlockedScopes,
        ];
    }

    private function resolveTheme(array $context): Theme
    {
        $theme = $context['theme'] ?? null;
        if ($theme instanceof Theme) {
            return $theme;
        }

        $themeId = $context['theme_id'] ?? null;
        if ($themeId) {
            return Theme::findOrFail($themeId);
        }

        throw new \InvalidArgumentException('SaasThemeCanvasHost requires a Theme instance or theme_id in context.');
    }
}
