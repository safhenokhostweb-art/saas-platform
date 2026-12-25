<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Fidelity;

/**
 * Immutable fidelity payload: the cleaned authored HTML/CSS/JS that full
 * fidelity rendering treats as the source of truth.
 *
 * `html`/`css`/`js` are the cleaned (DOM-safe) authored inputs. `sanitized*`
 * are the AST/sanitizer outputs stored on block props for full fidelity.
 * Hydration must never mutate these values; consumers either read them or
 * call the explicit with*() copy helpers.
 */
final class FidelityPayload
{
    public function __construct(
        public readonly string $html,
        public readonly string $css,
        public readonly string $js,
        public readonly ?string $sanitizedHtml = null,
        public readonly ?string $sanitizedCss = null,
        public readonly ?string $sanitizedJs = null,
    ) {}

    public function sanitizedHtml(): string
    {
        return $this->sanitizedHtml ?? $this->html;
    }

    public function sanitizedCss(): string
    {
        return $this->sanitizedCss ?? $this->css;
    }

    public function sanitizedJs(): string
    {
        return $this->sanitizedJs ?? $this->js;
    }

    public function hasHtml(): bool
    {
        return trim($this->sanitizedHtml()) !== '';
    }

    public function hasCss(): bool
    {
        return trim($this->sanitizedCss()) !== '';
    }

    public function hasJs(): bool
    {
        return trim($this->sanitizedJs()) !== '';
    }

    public function withSanitized(?string $html, ?string $css, ?string $js): self
    {
        return new self(
            $this->html,
            $this->css,
            $this->js,
            $html,
            $css,
            $js,
        );
    }

    /** @return array{html: string, css: string, js: string, sanitized_html: ?string, sanitized_css: ?string, sanitized_js: ?string} */
    public function toArray(): array
    {
        return [
            'html' => $this->html,
            'css' => $this->css,
            'js' => $this->js,
            'sanitized_html' => $this->sanitizedHtml,
            'sanitized_css' => $this->sanitizedCss,
            'sanitized_js' => $this->sanitizedJs,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['html'] ?? ''),
            (string) ($data['css'] ?? ''),
            (string) ($data['js'] ?? ''),
            isset($data['sanitized_html']) ? (string) $data['sanitized_html'] : null,
            isset($data['sanitized_css']) ? (string) $data['sanitized_css'] : null,
            isset($data['sanitized_js']) ? (string) $data['sanitized_js'] : null,
        );
    }
}
