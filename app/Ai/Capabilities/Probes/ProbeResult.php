<?php

namespace App\Ai\Capabilities\Probes;

/**
 * Resultado compacto de um probe: o que achou, quanto vale (quando aplicável) e quais registros sustentam.
 */
final class ProbeResult
{
    public const AMOUNT_CONFIRMED = 'confirmed';

    public const AMOUNT_RECOVERABLE = 'recoverable';

    public const AMOUNT_SAVING = 'saving';

    public const AMOUNT_ESTIMATE = 'estimate';

    public const AMOUNT_COMMERCIAL_OPPORTUNITY = 'commercial_opportunity';

    public const AMOUNT_CLASSES = [
        self::AMOUNT_CONFIRMED,
        self::AMOUNT_RECOVERABLE,
        self::AMOUNT_SAVING,
        self::AMOUNT_ESTIMATE,
        self::AMOUNT_COMMERCIAL_OPPORTUNITY,
    ];

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<array{entity_type: string, id: string, label: string}>  $records
     * @param  list<string>  $assumptions
     */
    private function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly bool $attention,
        public readonly string $summary,
        public readonly array $facts = [],
        public readonly array $records = [],
        public readonly int $count = 0,
        public readonly ?float $amount = null,
        public readonly ?string $amountClass = null,
        public readonly array $assumptions = [],
    ) {}

    public static function clear(CapabilityProbe $probe, string $summary, array $facts = []): self
    {
        return new self($probe->key(), $probe->label(), false, $summary, $facts);
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<array{entity_type: string, id: string, label: string}>  $records
     * @param  list<string>  $assumptions
     */
    public static function attention(
        CapabilityProbe $probe,
        string $summary,
        int $count,
        array $records = [],
        array $facts = [],
        ?float $amount = null,
        ?string $amountClass = null,
        array $assumptions = [],
    ): self {
        return new self(
            $probe->key(),
            $probe->label(),
            true,
            $summary,
            $facts,
            array_slice($records, 0, 10),
            $count,
            $amount === null ? null : round($amount, 2),
            $amount === null ? null : $amountClass,
            $assumptions,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'probe_ref' => $this->key,
            'label' => $this->label,
            'status' => $this->attention ? 'attention' : 'ok',
            'summary' => $this->summary,
            'count' => $this->attention ? $this->count : null,
            'amount' => $this->amount,
            'amount_class' => $this->amountClass,
            'facts' => $this->facts ?: null,
            'records' => $this->records ?: null,
            'assumptions' => $this->assumptions ?: null,
        ], fn ($value) => $value !== null);
    }
}
