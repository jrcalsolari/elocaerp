<?php

namespace App\Ai\Capabilities\Audit;

/**
 * Resultado de uma verificação de auditoria: aprovado ou reprovado, gravidade, registros afetados
 * e, quando existir, a correção que o copiloto pode preparar (sempre sob aprovação).
 */
final class AuditResult
{
    public const SEVERITIES = ['critical', 'high', 'medium', 'low'];

    /**
     * @param  list<array{entity_type: string, id: string, label: string}>  $records
     * @param  array{tool: string, label: string}|null  $correction
     */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $passed,
        public readonly string $summary,
        public readonly string $severity = 'low',
        public readonly int $count = 0,
        public readonly array $records = [],
        public readonly ?array $correction = null,
    ) {}

    public static function passed(AuditCheck $check, string $summary): self
    {
        return new self($check->key(), $check->label(), true, $summary);
    }

    /**
     * @param  list<array{entity_type: string, id: string, label: string}>  $records
     * @param  array{tool: string, label: string}|null  $correction
     */
    public static function failed(AuditCheck $check, string $summary, string $severity, int $count, array $records = [], ?array $correction = null): self
    {
        return new self(
            $check->key(),
            $check->label(),
            false,
            $summary,
            in_array($severity, self::SEVERITIES, true) ? $severity : 'medium',
            $count,
            array_slice($records, 0, 10),
            $correction,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'check_ref' => $this->key,
            'label' => $this->label,
            'status' => $this->passed ? 'passed' : 'failed',
            'summary' => $this->summary,
            'severity' => $this->passed ? null : $this->severity,
            'count' => $this->passed ? null : $this->count,
            'records' => $this->records ?: null,
            'correction' => $this->passed ? null : $this->correction,
        ], fn ($value) => $value !== null);
    }
}
