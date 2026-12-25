<?php

namespace App\Services\AssetProvisioning;

use DOMElement;
use DOMNode;
use DOMXPath;
use SaaSPlatform\ThemeRuntime\Import\ImportNode;

/**
 * Semantic role classifier for imported DOM nodes (Phase 1).
 *
 * The RoleRegistry is the single place that maps authored markup patterns
 * (tags, classes, ARIA/data attributes) onto semantic roles such as
 * `header.brand`, `footer.columns` or `section.cta`. The extractor records
 * the resulting roles on the Import IR nodes so adapters can work from
 * normalized structure instead of re-querying class-name heuristics.
 */
final class RoleRegistry
{
    /** @var array<string, list<array{role: string, matcher: callable}>> */
    private array $rules = [];

    public function __construct()
    {
        $this->rules = [
            'header' => $this->headerRules(),
            'footer' => $this->footerRules(),
            'section' => $this->sectionRules(),
        ];
    }

    /**
     * Register a custom role matcher for a kind. Registered rules are checked
     * before the defaults.
     */
    public function register(string $kind, string $role, callable $matcher): void
    {
        $this->rules[$kind] ??= [];
        array_unshift($this->rules[$kind], ['role' => $role, 'matcher' => $matcher]);
    }

    /** @return list<string> */
    public function rolesFor(string $kind): array
    {
        $roles = [];
        foreach ($this->rules[$kind] ?? [] as $rule) {
            $roles[] = $rule['role'];
        }

        return array_values(array_unique($roles));
    }

    public function roleFor(string $kind, DOMElement $element): string
    {
        $kind = $this->normalizeKind($kind);
        foreach ($this->rules[$kind] ?? [] as $rule) {
            if (($rule['matcher'])($element)) {
                return $rule['role'];
            }
        }

        return $kind . '.node';
    }

    /**
     * Build the serializable ImportNode tree from a document body.
     *
     * @return list<ImportNode>
     */
    public function classifyTree(string $kind, DOMXPath $xpath, ?DOMElement $scope = null): array
    {
        $nodes = [];
        $query = $scope instanceof DOMElement ? './*' : '/html/body/*';
        foreach ($xpath->query($query, $scope) ?: [] as $child) {
            if ($child instanceof DOMElement) {
                $nodes[] = $this->nodeFromElement($kind, $child);
            }
        }

        return $nodes;
    }

    private function nodeFromElement(string $kind, DOMElement $element): ImportNode
    {
        $attributes = [];
        if ($element->hasAttributes()) {
            foreach ($element->attributes as $attribute) {
                if ($attribute !== null) {
                    $attributes[(string) $attribute->nodeName] = (string) $attribute->nodeValue;
                }
            }
        }

        $children = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $this->nodeFromElement($kind, $child);
            }
        }

        $text = $this->normalizeText($element->textContent ?? '');
        $role = $this->roleFor($kind, $element);

        return new ImportNode(
            strtolower($element->tagName),
            $attributes,
            $text,
            $children,
            $role,
            $this->bindingsFor($element),
        );
    }

    /** @return array<string, mixed> */
    private function bindingsFor(DOMElement $element): array
    {
        $bindings = [];
        foreach (['id', 'href', 'src', 'alt', 'placeholder', 'type', 'name', 'aria-label'] as $attr) {
            $value = trim($element->getAttribute($attr));
            if ($value !== '') {
                $bindings[$attr] = mb_substr($value, 0, 300);
            }
        }

        return $bindings;
    }

    private function normalizeText(string $text): string
    {
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return trim($text);
    }

    private function normalizeKind(string $kind): string
    {
        $kind = strtolower(trim($kind));
        $aliases = ['nav_header' => 'header', 'nav_footer' => 'footer', 'section_base' => 'section'];

        return $aliases[$kind] ?? $kind;
    }

    /** @return list<array{role: string, matcher: callable}> */
    private function headerRules(): array
    {
        return [
            ['role' => 'header.root', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'header'],
            ['role' => 'header.mobile_bottom_bar', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['tb-mobile-bottom-bar', 'mobile-bottom-bar', 'mobile_bottom_bar']) || $e->getAttribute('data-tb-mobile-bottom-bar') !== ''],
            ['role' => 'header.topbar', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['tb-corp-topbar', 'topbar', 'top-bar']) || $e->getAttribute('data-tb-header-element') === 'topbar'],
            ['role' => 'header.brand', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['brand', 'logo', 'tb-corp-brand', 'site-brand', 'header-brand']) || in_array(strtolower($e->getAttribute('data-tb-header-element')), ['brand', 'logo'], true)],
            ['role' => 'header.search', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'input' && strtolower($e->getAttribute('type')) === 'search' || self::hasAnyClass($e, ['search', 'header-search'])],
            ['role' => 'header.dark_toggle', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['dark-toggle', 'theme-toggle', 'theme', 'dark-mode']) || str_contains(strtolower($e->getAttribute('aria-label')), 'theme')],
            ['role' => 'header.nav', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'nav' || self::hasAnyClass($e, ['tb-corp-nav-list', 'nav-links', 'menu'])],
            ['role' => 'header.nav_item', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'li'],
            ['role' => 'header.action', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['a', 'button'], true) && self::hasAnyClass($e, ['btn', 'cta', 'button'])],
            ['role' => 'header.media', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['img', 'svg', 'picture', 'video'], true)],
        ];
    }

    /** @return list<array{role: string, matcher: callable}> */
    private function footerRules(): array
    {
        return [
            ['role' => 'footer.root', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'footer'],
            ['role' => 'footer.brand', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['footer-brand', 'brand', 'logo']) || $e->getAttribute('data-widget-slot') === 'brand'],
            ['role' => 'footer.social', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['social', 'social-row', 'social-links']) || $e->getAttribute('data-widget-slot') === 'social'],
            ['role' => 'footer.newsletter', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['newsletter', 'subscribe']) || strtolower($e->tagName) === 'form'],
            ['role' => 'footer.columns', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['columns', 'footer-columns', 'grid']) || $e->getAttribute('data-widget-slot') === 'columns'],
            ['role' => 'footer.column_title', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['h2', 'h3', 'h4', 'h5', 'h6', 'strong'], true)],
            ['role' => 'footer.copyright', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['copyright', 'footer-copyright']) || str_contains(strtolower($e->textContent ?? ''), '©')],
            ['role' => 'footer.legal', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['legal', 'footer-legal', 'footer-bottom']) || $e->getAttribute('data-widget-slot') === 'bottom'],
            ['role' => 'footer.links', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'ul' || strtolower($e->tagName) === 'ol'],
            ['role' => 'footer.link', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'a' || strtolower($e->tagName) === 'button'],
            ['role' => 'footer.media', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['img', 'svg', 'picture', 'video'], true)],
        ];
    }

    /** @return list<array{role: string, matcher: callable}> */
    private function sectionRules(): array
    {
        return [
            ['role' => 'section.root', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['section', 'main'], true) || $e->getAttribute('data-widget-slot') === 'section'],
            ['role' => 'section.badge', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['badge', 'eyebrow', 'pill', 'chip'])],
            ['role' => 'section.heading', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong'], true)],
            ['role' => 'section.text', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['p', 'span', 'li'], true)],
            ['role' => 'section.cta', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['a', 'button'], true) && self::hasAnyClass($e, ['btn', 'button', 'cta'])],
            ['role' => 'section.buttons', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['buttons', 'actions', 'cta-group'])],
            ['role' => 'section.card_grid', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['grid', 'cards', 'features'])],
            ['role' => 'section.card', 'matcher' => static fn (DOMElement $e): bool => self::hasAnyClass($e, ['card', 'feature', 'testimonial', 'pricing'])],
            ['role' => 'section.media', 'matcher' => static fn (DOMElement $e): bool => in_array(strtolower($e->tagName), ['img', 'svg', 'picture', 'video', 'figure'], true)],
            ['role' => 'section.link', 'matcher' => static fn (DOMElement $e): bool => strtolower($e->tagName) === 'a'],
        ];
    }

    /** @param list<string> $needles */
    private static function hasAnyClass(DOMElement $element, array $needles): bool
    {
        $classes = preg_split('/\s+/', strtolower(trim($element->getAttribute('class')))) ?: [];
        foreach ($needles as $needle) {
            foreach ($classes as $class) {
                if ($class === strtolower($needle) || str_contains($class, strtolower($needle))) {
                    return true;
                }
            }
        }

        return false;
    }
}
