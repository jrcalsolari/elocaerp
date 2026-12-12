<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Enums\ContractAdjustmentIndex;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reajuste contratual da locação: calcula a data do próximo reajuste e aplica o percentual ao valor recorrente
 * (itens, totais e ciclos de faturamento ainda não faturados). Todo número sai daqui, nunca do modelo de IA.
 */
class RentalAdjustmentService
{
    /** Percentual mínimo aceito: índices como o IGP-M podem ser negativos. */
    public const MIN_PERCENT = -50.0;

    public const MAX_PERCENT = 100.0;

    private const CLOSED_STATUSES = [CommercialDocumentStatus::Cancelled, CommercialDocumentStatus::Completed];

    /** Só contrato vigente reajusta: rascunho e aguardando aprovação ainda não foram fechados com o cliente. */
    public const IN_FORCE_STATUSES = [CommercialDocumentStatus::Approved, CommercialDocumentStatus::Active];

    public function frequencyMonths(CommercialDocument $rental): int
    {
        return max(1, (int) ($rental->adjustment_frequency_months ?: 12));
    }

    /**
     * Data em que o próximo reajuste passa a valer: último reajuste (ou data-base, ou início) + periodicidade.
     */
    public function nextAdjustmentDate(CommercialDocument $rental): ?CarbonImmutable
    {
        if ($rental->adjustment_index === null) {
            return null;
        }

        $base = $rental->last_adjusted_at ?? $rental->adjustment_base_date ?? $rental->start_date;

        return $base === null
            ? null
            : CarbonImmutable::parse($base)->startOfDay()->addMonthsNoOverflow($this->frequencyMonths($rental));
    }

    public function isDue(CommercialDocument $rental, ?CarbonImmutable $today = null): bool
    {
        $next = $this->nextAdjustmentDate($rental);

        return $next !== null && $this->isInForce($rental) && $next->lte($today ?? CarbonImmutable::today());
    }

    /**
     * Percentual que vale para o reajuste: o fixo combinado no contrato ou o índice informado pelo usuário.
     */
    public function resolvePercent(CommercialDocument $rental, ?float $informedPercent): float
    {
        $index = $this->index($rental);

        if ($index === null) {
            throw new InvalidArgumentException("A locação {$rental->number} não tem reajuste previsto no contrato.");
        }

        if ($index === ContractAdjustmentIndex::Fixed) {
            if ($rental->adjustment_percent === null) {
                throw new InvalidArgumentException("A locação {$rental->number} tem reajuste fixo sem percentual cadastrado.");
            }

            return (float) $rental->adjustment_percent;
        }

        if ($informedPercent === null) {
            throw new InvalidArgumentException("Informe o percentual oficial do {$index->label()} acumulado no período; o sistema não tem a série do índice.");
        }

        return $informedPercent;
    }

    /**
     * Prévia do reajuste sem gravar nada.
     *
     * @return array{rental_id: string, number: string, index: string, index_label: string, percent: float, factor: float, effective_date: string, total_before: float, total_after: float, cycles: int, cycles_amount_before: float, cycles_amount_after: float, underbilled: array{billed_at_old_price: float, difference: float, cycles: int, cycle_ids: list<string>}}
     */
    public function preview(CommercialDocument $rental, ?float $informedPercent = null): array
    {
        $this->assertAdjustable($rental);
        $percent = $this->resolvePercent($rental, $informedPercent);
        $this->assertPercent($percent);

        $next = $this->nextAdjustmentDate($rental);

        if ($next === null) {
            throw new InvalidArgumentException("A locação {$rental->number} não tem data de início nem data-base para contar o reajuste.");
        }

        if ($next->gt(CarbonImmutable::today())) {
            throw new InvalidArgumentException("O reajuste da locação {$rental->number} só vence em {$next->format('d/m/Y')}.");
        }

        $factor = 1 + ($percent / 100);
        $effective = $next;
        $cycles = $this->adjustableCycles($rental, $effective);
        $cyclesBefore = round((float) $cycles->sum('amount'), 2);
        $index = $this->index($rental);

        return [
            'rental_id' => $rental->id,
            'number' => (string) $rental->number,
            'index' => $index->value,
            'index_label' => $index->label(),
            'percent' => round($percent, 4),
            'factor' => round($factor, 6),
            'effective_date' => $effective->toDateString(),
            'total_before' => round((float) $rental->total, 2),
            'total_after' => round((float) $rental->total * $factor, 2),
            'cycles' => $cycles->count(),
            'cycles_amount_before' => $cyclesBefore,
            'cycles_amount_after' => round($cycles->sum(fn (BillingCycle $cycle) => round((float) $cycle->amount * $factor, 2)), 2),
            'underbilled' => $this->underbilled($rental, $percent),
        ];
    }

    /**
     * Aplica o reajuste: itens, totais, acréscimo e ciclos ainda não faturados a partir da data de vigência.
     *
     * @return array<string, mixed> mesma estrutura da prévia
     */
    public function apply(CommercialDocument $rental, ?float $informedPercent = null): array
    {
        return DB::transaction(function () use ($rental, $informedPercent) {
            /** Trava a locação e recalcula: dois cliques (ou duas confirmações) não reajustam duas vezes. */
            $rental = CommercialDocument::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $preview = $this->preview($rental, $informedPercent);
            $factor = $preview['factor'];

            foreach ($rental->items()->get() as $item) {
                $item->update([
                    'unit_price' => round((float) $item->unit_price * $factor, 2),
                    'discount' => $item->discount !== null ? round((float) $item->discount * $factor, 2) : null,
                    'total' => round((float) $item->total * $factor, 2),
                ]);
            }

            foreach ($this->adjustableCycles($rental, CarbonImmutable::parse($preview['effective_date'])) as $cycle) {
                $cycle->update(['amount' => round((float) $cycle->amount * $factor, 2)]);
            }

            $metadata = $rental->metadata ?? [];

            if (isset($metadata['surcharge_amount']) && is_numeric($metadata['surcharge_amount'])) {
                $metadata['surcharge_amount'] = round((float) $metadata['surcharge_amount'] * $factor, 2);
            }

            $metadata['adjustments'] = [
                ...($metadata['adjustments'] ?? []),
                [
                    'effective_date' => $preview['effective_date'],
                    'index' => $preview['index'],
                    'percent' => $preview['percent'],
                    'total_before' => $preview['total_before'],
                    'total_after' => $preview['total_after'],
                    'underbilled_cycles' => $preview['underbilled']['cycles'],
                    'underbilled_cycle_ids' => $preview['underbilled']['cycle_ids'],
                    'billed_at_old_price' => $preview['underbilled']['billed_at_old_price'],
                    'difference' => $preview['underbilled']['difference'],
                    'applied_at' => now()->toIso8601String(),
                    'applied_by' => auth()->id(),
                ],
            ];

            $rental->update(array_filter([
                'subtotal' => $rental->subtotal !== null ? round((float) $rental->subtotal * $factor, 2) : null,
                'discount' => $rental->discount !== null ? round((float) $rental->discount * $factor, 2) : null,
                'total' => $preview['total_after'],
                'metadata' => $metadata,
                'last_adjusted_at' => $preview['effective_date'],
                'adjustment_percent' => $preview['index'] === ContractAdjustmentIndex::Fixed->value ? null : $preview['percent'],
            ], fn ($value) => $value !== null));

            activity()
                ->performedOn($rental)
                ->causedBy(auth()->user())
                ->withProperties($preview)
                ->log("Reajuste {$preview['index_label']} de ".number_format($preview['percent'], 2, ',', '.')."% aplicado a partir de {$preview['effective_date']}");

            return $preview;
        });
    }

    public function isClosed(CommercialDocument $rental): bool
    {
        return in_array($this->status($rental), self::CLOSED_STATUSES, true);
    }

    public function isInForce(CommercialDocument $rental): bool
    {
        return in_array($this->status($rental), self::IN_FORCE_STATUSES, true);
    }

    private function status(CommercialDocument $rental): ?CommercialDocumentStatus
    {
        return $rental->status instanceof CommercialDocumentStatus
            ? $rental->status
            : CommercialDocumentStatus::tryFrom((string) $rental->status);
    }

    private function index(CommercialDocument $rental): ?ContractAdjustmentIndex
    {
        $index = $rental->adjustment_index;

        return $index instanceof ContractAdjustmentIndex ? $index : ContractAdjustmentIndex::tryFrom((string) $index);
    }

    /**
     * Valor já faturado pelo preço antigo em períodos que começaram depois da data do reajuste (diferença a cobrar).
     * Ciclo que já entrou na diferença de um reajuste anterior tem o preço devido corrigido por aquele reajuste
     * antes de aplicar o novo percentual (reajustes acumulados são compostos, não somados).
     *
     * @return array{billed_at_old_price: float, difference: float, cycles: int, cycle_ids: list<string>}
     */
    public function underbilled(CommercialDocument $rental, float $percent): array
    {
        $next = $this->nextAdjustmentDate($rental);

        if ($next === null || $next->gt(CarbonImmutable::today())) {
            return ['billed_at_old_price' => 0.0, 'difference' => 0.0, 'cycles' => 0, 'cycle_ids' => []];
        }

        $cycles = $rental->billingCycles()
            ->whereDate('period_start', '>=', $next->toDateString())
            ->where('status', '!=', 'cancelled')
            ->where(fn ($query) => $query->where('status', '!=', 'pending')->orWhereHas('financialTitle'))
            ->get(['id', 'amount']);
        $priorFactors = $this->priorUnderbilledFactors($rental);

        return [
            'billed_at_old_price' => round((float) $cycles->sum('amount'), 2),
            'difference' => round((float) $cycles->sum(
                fn (BillingCycle $cycle) => (float) $cycle->amount * ($priorFactors[(string) $cycle->id] ?? 1.0) * $percent / 100,
            ), 2),
            'cycles' => $cycles->count(),
            'cycle_ids' => $cycles->map(fn (BillingCycle $cycle) => (string) $cycle->id)->values()->all(),
        ];
    }

    /**
     * Fator acumulado dos reajustes anteriores para cada ciclo que já foi contado como faturado pelo preço antigo.
     *
     * @return array<string, float>
     */
    private function priorUnderbilledFactors(CommercialDocument $rental): array
    {
        $factors = [];

        foreach ($rental->metadata['adjustments'] ?? [] as $entry) {
            if (! is_array($entry) || ! is_numeric($entry['percent'] ?? null)) {
                continue;
            }

            foreach ((array) ($entry['underbilled_cycle_ids'] ?? []) as $cycleId) {
                $factors[(string) $cycleId] = ($factors[(string) $cycleId] ?? 1.0) * (1 + (float) $entry['percent'] / 100);
            }
        }

        return $factors;
    }

    /**
     * @return Collection<int, BillingCycle>
     */
    private function adjustableCycles(CommercialDocument $rental, CarbonImmutable $effective)
    {
        return $rental->billingCycles()
            ->where('status', 'pending')
            ->whereDate('period_start', '>=', $effective->toDateString())
            ->whereDoesntHave('financialTitle')
            ->orderBy('cycle_number')
            ->get();
    }

    private function assertAdjustable(CommercialDocument $rental): void
    {
        if ($rental->type !== CommercialDocumentType::Rental) {
            throw new InvalidArgumentException('Reajuste só se aplica a locações.');
        }

        if ($this->isClosed($rental)) {
            throw new InvalidArgumentException("A locação {$rental->number} está encerrada ou cancelada.");
        }

        if (! $this->isInForce($rental)) {
            throw new InvalidArgumentException("A locação {$rental->number} ainda não está vigente (rascunho ou aguardando aprovação).");
        }
    }

    private function assertPercent(float $percent): void
    {
        if ($percent < self::MIN_PERCENT || $percent > self::MAX_PERCENT) {
            throw new InvalidArgumentException('Percentual de reajuste fora do intervalo aceito (−50% a 100%).');
        }
    }
}
