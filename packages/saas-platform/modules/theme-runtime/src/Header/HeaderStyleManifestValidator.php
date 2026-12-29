<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Header;

use InvalidArgumentException;
use SaaSPlatform\ThemeRuntime\Inspector\InspectorFieldRegistry;

/**
 * Validates Header Style Manifests against the Phase 0 Architecture Contract.
 *
 * Enforces:
 * - Required manifest fields and semver formatting
 * - `base_type === 'nav_header'`
 * - Valid `base_compatibility` constraint
 * - Optional `template_adapter` implements HeaderTemplateAdapterInterface
 * - `style_defaults` never contain Base `CONTENT_KEYS`
 * - `inspector_controls` use only the 3 canonical tabs (`content`, `style`, `advanced`),
 *   never create duplicate style-named groups, and pass InspectorFieldRegistry::normalizeField()
 */
final class HeaderStyleManifestValidator
{
    public const REQUIRED_BASE_TYPE = 'nav_header';

    /** Approved nested namespace for Style Manifest controls inside block.props. */
    public const STYLE_CONFIG_PREFIX = 'style_config.';

    public const MAX_DATA_PATH_DEPTH = 5;

    /** @var list<string> */
    private const FORBIDDEN_PATH_SEGMENTS = ['__proto__', 'constructor', 'prototype'];

    /** @var list<string> */
    private const ALLOWED_PANELS = ['content', 'style', 'advanced'];

    /** @var list<string> */
    private const FORBIDDEN_GROUP_SUBSTRINGS = [
        'هدر شرکتی شماره ۱',
        'هدر شرکتی 1',
        'تنظیمات corporate_v1',
        'تنظیمات اختصاصی corporate_v1',
        'رنگ‌های هدر شرکتی',
        'corporate_v1 settings',
    ];

    /**
     * Validate a raw manifest array.
     *
     * @param  array<string, mixed>  $raw
     * @return array{ok: bool, errors: list<string>}
     */
    public static function validate(array $raw): array
    {
        $errors = [];

        $id = $raw['id'] ?? null;
        if (!is_string($id) || trim($id) === '' || !preg_match('/^[a-z0-9][a-z0-9_-]*$/i', trim($id))) {
            $errors[] = 'Manifest field "id" must be a non-empty alphanumeric/dash/underscore identifier.';
        }

        $version = $raw['version'] ?? null;
        if (!is_string($version) || !preg_match('/^\d+\.\d+\.\d+(?:-[A-Za-z0-9.-]+)?$/', trim($version))) {
            $errors[] = 'Manifest field "version" must be a valid semver string (e.g. "1.0.0").';
        }

        $baseType = $raw['base_type'] ?? null;
        if (!is_string($baseType) || trim($baseType) !== self::REQUIRED_BASE_TYPE) {
            $errors[] = 'Manifest field "base_type" must equal "' . self::REQUIRED_BASE_TYPE . '".';
        }

        $compatibility = $raw['base_compatibility'] ?? null;
        if (!is_string($compatibility) || trim($compatibility) === '' || !self::isValidCompatibility($compatibility)) {
            $errors[] = 'Manifest field "base_compatibility" must be a valid version constraint (e.g. "^1.0", "1.0.*", ">=1.0.0 <2.0.0", "1.0.0").';
        }

        if (isset($raw['template_adapter']) && $raw['template_adapter'] !== null && $raw['template_adapter'] !== '') {
            $adapter = $raw['template_adapter'];
            if (!is_string($adapter)) {
                $errors[] = 'Manifest field "template_adapter" must be a class name string or null.';
            } elseif (class_exists($adapter) && !is_subclass_of($adapter, HeaderTemplateAdapterInterface::class)) {
                $errors[] = "Template adapter \"{$adapter}\" must implement " . HeaderTemplateAdapterInterface::class . '.';
            }
        }

        if (isset($raw['css_assets']) && !is_array($raw['css_assets'])) {
            $errors[] = 'Manifest field "css_assets" must be a list of strings.';
        } elseif (is_array($raw['css_assets'] ?? null)) {
            foreach ($raw['css_assets'] as $idx => $asset) {
                if (!is_string($asset) || trim($asset) === '') {
                    $errors[] = "Manifest field \"css_assets[{$idx}]\" must be a non-empty string.";
                }
            }
        }

        if (isset($raw['optional_js_adapter']) && $raw['optional_js_adapter'] !== null && !is_string($raw['optional_js_adapter'])) {
            $errors[] = 'Manifest field "optional_js_adapter" must be a string or null.';
        }

        if (isset($raw['apply_mode']) && !in_array($raw['apply_mode'], ['fill', 'overwrite'], true)) {
            $errors[] = 'Manifest field "apply_mode" must be "fill" or "overwrite".';
        }

        if (isset($raw['style_defaults']) && !is_array($raw['style_defaults'])) {
            $errors[] = 'Manifest field "style_defaults" must be an associative array.';
        } elseif (is_array($raw['style_defaults'] ?? null)) {
            $contentKeys = HeaderStyleCatalog::contentKeys();
            foreach (array_keys($raw['style_defaults']) as $key) {
                if (is_string($key) && in_array($key, $contentKeys, true)) {
                    $errors[] = "Manifest \"style_defaults\" must not contain content-owned key \"{$key}\".";
                }
            }
        }

        if (isset($raw['inspector_controls']) && !is_array($raw['inspector_controls'])) {
            $errors[] = 'Manifest field "inspector_controls" must be an array of field definitions.';
        } elseif (is_array($raw['inspector_controls'] ?? null)) {
            $baseSchema = SharedHeaderSchema::schema();
            foreach ($raw['inspector_controls'] as $fieldKey => $fieldDef) {
                if (!is_string($fieldKey) || !is_array($fieldDef)) {
                    $errors[] = 'Each entry in "inspector_controls" must be a named array definition.';
                    continue;
                }

                $panel = $fieldDef['panel'] ?? 'content';
                if (!is_string($panel) || !in_array($panel, self::ALLOWED_PANELS, true)) {
                    $errors[] = "Inspector control \"{$fieldKey}\" uses invalid panel \"{$panel}\". Allowed: content, style, advanced.";
                }

                $group = $fieldDef['group'] ?? '';
                if (is_string($group) && $group !== '') {
                    $lowerGroup = mb_strtolower(trim($group));
                    foreach (self::FORBIDDEN_GROUP_SUBSTRINGS as $forbidden) {
                        if (str_contains($lowerGroup, mb_strtolower($forbidden))) {
                            $errors[] = "Inspector control \"{$fieldKey}\" uses forbidden style-named group \"{$group}\". Merge into existing standard groups instead.";
                            break;
                        }
                    }
                }

                if (($fieldDef['remove_base_capability'] ?? false) === true || ($fieldDef['hidden'] ?? false) === true && isset($baseSchema[$fieldKey])) {
                    $errors[] = "Inspector control \"{$fieldKey}\" may not remove or hide a public Base Header capability.";
                }

                if (array_key_exists('data_path', $fieldDef)) {
                    $dataPath = $fieldDef['data_path'];
                    if (!is_string($dataPath) || !self::isValidStyleDataPath($dataPath)) {
                        $errors[] = "Inspector control \"{$fieldKey}\" has invalid data_path. Allowed: nested paths under \"" . self::STYLE_CONFIG_PREFIX . '" (max depth ' . self::MAX_DATA_PATH_DEPTH . ').';
                    }
                }

                try {
                    InspectorFieldRegistry::normalizeField($fieldKey, $fieldDef);
                } catch (InvalidArgumentException $e) {
                    $errors[] = "Inspector control \"{$fieldKey}\" is invalid: " . $e->getMessage();
                }
            }
        }

        if (isset($raw['responsive_rules']) && !is_array($raw['responsive_rules'])) {
            $errors[] = 'Manifest field "responsive_rules" must be an array.';
        }

        if (isset($raw['preview_config']) && !is_array($raw['preview_config'])) {
            $errors[] = 'Manifest field "preview_config" must be an array.';
        }

        if (isset($raw['aliases'])) {
            if (!is_array($raw['aliases'])) {
                $errors[] = 'Manifest field "aliases" must be a list of non-empty strings.';
            } else {
                foreach ($raw['aliases'] as $idx => $alias) {
                    if (!is_string($alias) || trim($alias) === '') {
                        $errors[] = "Manifest field \"aliases[{$idx}]\" must be a non-empty string.";
                    }
                }
            }
        }

        return [
            'ok' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * Validate a nested Style configuration data path.
     * Only safe dotted paths under `style_config.*` are permitted.
     */
    public static function isValidStyleDataPath(string $path): bool
    {
        return self::parseStyleDataPath($path) !== null;
    }

    /**
     * Parse a validated `style_config.*` path into segments, or null if unsafe/invalid.
     *
     * @return list<string>|null
     */
    public static function parseStyleDataPath(string $path): ?array
    {
        $path = trim($path);
        if (!str_starts_with($path, self::STYLE_CONFIG_PREFIX)) {
            return null;
        }

        $segments = explode('.', $path);
        if (count($segments) < 2 || count($segments) > self::MAX_DATA_PATH_DEPTH) {
            return null;
        }

        $contentKeys = HeaderStyleCatalog::contentKeys();
        foreach ($segments as $i => $segment) {
            if ($segment === '' || in_array(strtolower($segment), self::FORBIDDEN_PATH_SEGMENTS, true)) {
                return null;
            }
            if (!preg_match('/^[a-z][a-z0-9_]*$/i', $segment)) {
                return null;
            }
            if ($i > 0 && in_array($segment, $contentKeys, true)) {
                return null;
            }
        }

        return $segments;
    }

    /**
     * Assert that a raw manifest array is valid; throw InvalidArgumentException otherwise.
     *
     * @param  array<string, mixed>  $raw
     */
    public static function assertValid(array $raw): void
    {
        $result = self::validate($raw);
        if (!$result['ok']) {
            throw new InvalidArgumentException(
                'Invalid HeaderStyleManifest: ' . implode(' | ', $result['errors'])
            );
        }
    }

    public static function isValidCompatibility(string $constraint): bool
    {
        $constraint = trim($constraint);
        if ($constraint === '*') {
            return true;
        }
        if (preg_match('/^\^?\d+(?:\.\d+){0,2}$/', $constraint)) {
            return true;
        }
        if (preg_match('/^\d+(?:\.\d+){0,2}\.\*$/', $constraint)) {
            return true;
        }
        if (preg_match('/^(?:>=|<=|>|<|=)\d+(?:\.\d+){0,2}(?:\s+(?:>=|<=|>|<|=)\d+(?:\.\d+){0,2})*$/', $constraint)) {
            return true;
        }

        return false;
    }

    public static function matchesCompatibility(string $constraint, string $baseVersion): bool
    {
        $constraint = trim($constraint);
        $baseVersion = trim($baseVersion);
        if ($constraint === '*') {
            return true;
        }
        if (!self::isValidCompatibility($constraint) || !preg_match('/^\d+(?:\.\d+){0,2}/', $baseVersion)) {
            return false;
        }

        // Caret constraint: ^1.0 => >=1.0.0 <2.0.0 ; ^0.2 => >=0.2.0 <0.3.0
        if (str_starts_with($constraint, '^')) {
            $target = substr($constraint, 1);
            $parts = array_map('intval', explode('.', $target));
            $major = $parts[0] ?? 0;
            $minor = $parts[1] ?? 0;
            $lower = sprintf('%d.%d.%d', $major, $minor, $parts[2] ?? 0);
            $upper = $major > 0
                ? sprintf('%d.0.0', $major + 1)
                : sprintf('0.%d.0', $minor + 1);

            return version_compare($baseVersion, $lower, '>=')
                && version_compare($baseVersion, $upper, '<');
        }

        // Wildcard constraint: 1.0.* => >=1.0.0 <1.1.0 ; 1.* => >=1.0.0 <2.0.0
        if (str_ends_with($constraint, '.*')) {
            $prefix = substr($constraint, 0, -2);
            $parts = array_map('intval', explode('.', $prefix));
            if (count($parts) === 1) {
                $lower = sprintf('%d.0.0', $parts[0]);
                $upper = sprintf('%d.0.0', $parts[0] + 1);
            } else {
                $lower = sprintf('%d.%d.0', $parts[0], $parts[1]);
                $upper = sprintf('%d.%d.0', $parts[0], $parts[1] + 1);
            }

            return version_compare($baseVersion, $lower, '>=')
                && version_compare($baseVersion, $upper, '<');
        }

        // Exact version: 1.0.0
        if (preg_match('/^\d+(?:\.\d+){0,2}$/', $constraint)) {
            return version_compare($baseVersion, self::normalizeSemver($constraint), '==');
        }

        // Range comparisons: >=1.0.0 <2.0.0
        $clauses = preg_split('/\s+/', $constraint) ?: [];
        foreach ($clauses as $clause) {
            if (!preg_match('/^(>=|<=|>|<|=)(.+)$/', $clause, $m)) {
                return false;
            }
            $op = $m[1] === '=' ? '==' : $m[1];
            if (!version_compare($baseVersion, self::normalizeSemver($m[2]), $op)) {
                return false;
            }
        }

        return true;
    }

    private static function normalizeSemver(string $version): string
    {
        $parts = explode('.', trim($version));

        return sprintf(
            '%d.%d.%d',
            (int) ($parts[0] ?? 0),
            (int) ($parts[1] ?? 0),
            (int) ($parts[2] ?? 0)
        );
    }
}
