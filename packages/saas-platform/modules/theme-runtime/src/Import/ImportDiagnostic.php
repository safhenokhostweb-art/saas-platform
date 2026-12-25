<?php

declare(strict_types=1);

namespace SaaSPlatform\ThemeRuntime\Import;

/**
 * A non-fatal (or fatal) diagnostic collected while turning authored markup
 * into an Import IR. Diagnostics replace loose warning arrays inside the
 * importer while preserving their human-readable messages for the Studio.
 */
final class ImportDiagnostic
{
    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_ERROR = 'error';

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $code,
        public readonly string $message,
        public readonly string $severity = self::SEVERITY_WARNING,
        public readonly array $context = [],
    ) {}

    public static function warning(string $code, string $message, array $context = []): self
    {
        return new self($code, $message, self::SEVERITY_WARNING, $context);
    }

    public static function info(string $code, string $message, array $context = []): self
    {
        return new self($code, $message, self::SEVERITY_INFO, $context);
    }

    public static function error(string $code, string $message, array $context = []): self
    {
        return new self($code, $message, self::SEVERITY_ERROR, $context);
    }

    public function isWarning(): bool
    {
        return $this->severity !== self::SEVERITY_INFO;
    }

    /** @return array{code: string, message: string, severity: string, context: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'message' => $this->message,
            'severity' => $this->severity,
            'context' => $this->context,
        ];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (string) ($data['code'] ?? 'import.notice'),
            (string) ($data['message'] ?? ''),
            (string) ($data['severity'] ?? self::SEVERITY_WARNING),
            is_array($data['context'] ?? null) ? $data['context'] : [],
        );
    }
}
