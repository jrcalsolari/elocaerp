<?php

namespace App\Services\Commercial;

use App\Enums\CommercialDocumentType;
use App\Enums\FinancialTitleChargeKind;
use App\Enums\FinancialTitleType;
use App\Models\CommercialDocument;
use App\Models\FinancialTitle;
use App\Services\Financial\FinancialTitleService;
use App\Services\Operation\RentalOperationalStatusService;
use App\Support\Fiscal\BillingCycleSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cobranças contratuais da locação (multas e diferença de reajuste), calculadas pelo servidor a partir das condições do contrato e dos fatos
 * (devoluções físicas, ciclos, títulos já cobrados). Cobrar gera um título a receber marcado com charge_kind,
 * o que impede cobrar duas vezes a mesma multa.
 */
class ContractPenaltyService
{
    public function __construct(
        private readonly RentalOperationalStatusService $operational,
        private readonly FinancialTitleService $titles,
    ) {}

    /**
     * Multa por atraso na devolução: dias após o término até a última devolução (ou até hoje, se ainda há
     * equipamento com o cliente) × multa diária, menos o que já foi cobrado.
     *
     * @return array{kind: string, rental_id: string, number: string, end_date: string, reference_date: string, still_out: bool, days: int, daily_fee: float, gross: float, already_charged: float, due: float, premises: list<string>}|null
     */
    public function lateReturn(CommercialDocument $rental, ?CarbonImmutable $today = null): ?array
    {
        $today ??= CarbonImmutable::today();
        $fee = (float) ($rental->late_return_daily_fee ?? 0);

        if ($rental->type !== CommercialDocumentType::Rental || $fee <= 0 || $rental->end_date === null) {
            return null;
        }

        $endDate = CarbonImmutable::parse($rental->end_date)->startOfDay();
        $progress = $this->operational->progress($rental);

        if ((float) ($progress['shipped'] ?? 0) <= 0) {
            return null;
        }

        $stillOut = (float) ($progress['in_possession'] ?? 0) > 0.0001;
        $reference = $stillOut ? $today : $this->lastReturnDate($rental);

        if ($reference === null || $reference->lte($endDate)) {
            return null;
        }

        $days = (int) $endDate->diffInDays($reference);
        $gross = round($days * $fee, 2);
        $charged = $this->alreadyCharged($rental, FinancialTitleChargeKind::LateReturnPenalty);

        return [
            'kind' => FinancialTitleChargeKind::LateReturnPenalty->value,
            'rental_id' => $rental->id,
            'number' => (string) $rental->number,
            'end_date' => $endDate->toDateString(),
            'reference_date' => $reference->toDateString(),
            'still_out' => $stillOut,
            'days' => $days,
            'daily_fee' => $fee,
            'gross' => $gross,
            'already_charged' => $charged,
            'due' => max(0, round($gross - $charged, 2)),
            'premises' => array_values(array_filter([
                'Término do contrato: '.$endDate->format('d/m/Y').'.',
                $stillOut
                    ? 'Equipamento ainda com o cliente: atraso contado até hoje ('.$reference->format('d/m/Y').').'
                    : 'Última devolução recebida em '.$reference->format('d/m/Y').'.',
                "{$days} dia(s) de atraso × multa diária de ".$this->money($fee).'.',
                $charged > 0 ? 'Já cobrado antes: '.$this->money($charged).'.' : null,
            ])),
        ];
    }

    /**
     * Multa rescisória: percentual do contrato sobre o valor restante entre o encerramento antecipado e o término.
     * O valor restante é o valor recorrente proporcional aos dias que faltavam (valor do período ÷ dias do período).
     *
     * @return array{kind: string, rental_id: string, number: string, end_date: string, termination_date: string, remaining_days: int, period_days: int, period_amount: float, remaining_value: float, percent: float, gross: float, already_charged: float, due: float, premises: list<string>}|null
     */
    public function earlyTermination(CommercialDocument $rental, ?CarbonImmutable $terminationDate = null): ?array
    {
        $percent = (float) ($rental->early_termination_penalty_percent ?? 0);

        if ($rental->type !== CommercialDocumentType::Rental || $percent <= 0 || $rental->end_date === null) {
            return null;
        }

        /** Rescisão só existe para contrato já encerrado ou cancelado; contrato vigente não paga multa rescisória. */
        if (! app(RentalAdjustmentService::class)->isClosed($rental)) {
            return null;
        }

        $terminationDate ??= $this->lastReturnDate($rental);

        if ($terminationDate === null) {
            return null;
        }

        $endDate = CarbonImmutable::parse($rental->end_date)->startOfDay();

        if ($terminationDate->gte($endDate)) {
            return null;
        }

        $frequency = BillingCycleSchedule::resolveMetadata($rental->metadata ?? [])['billing_frequency'];
        $periodEnd = CarbonImmutable::parse(BillingCycleSchedule::advanceDueDate($terminationDate->toMutable(), $frequency));
        $periodDays = max(1, (int) $terminationDate->diffInDays($periodEnd));
        $periodAmount = round((float) $rental->total, 2);
        $remainingDays = (int) $terminationDate->diffInDays($endDate);
        $remainingValue = round($periodAmount / $periodDays * $remainingDays, 2);
        $gross = round($remainingValue * $percent / 100, 2);
        $charged = $this->alreadyCharged($rental, FinancialTitleChargeKind::EarlyTerminationPenalty);

        return [
            'kind' => FinancialTitleChargeKind::EarlyTerminationPenalty->value,
            'rental_id' => $rental->id,
            'number' => (string) $rental->number,
            'end_date' => $endDate->toDateString(),
            'termination_date' => $terminationDate->toDateString(),
            'remaining_days' => $remainingDays,
            'period_days' => $periodDays,
            'period_amount' => $periodAmount,
            'remaining_value' => $remainingValue,
            'percent' => $percent,
            'gross' => $gross,
            'already_charged' => $charged,
            'due' => max(0, round($gross - $charged, 2)),
            'premises' => array_values(array_filter([
                'Encerramento em '.$terminationDate->format('d/m/Y').', término previsto em '.$endDate->format('d/m/Y')." ({$remainingDays} dia(s) restantes).",
                'Valor recorrente de '.$this->money($periodAmount)." por período de {$periodDays} dia(s), proporcional aos dias restantes: ".$this->money($remainingValue).'.',
                'Multa rescisória de '.number_format($percent, 2, ',', '.').'% sobre o valor restante.',
                $charged > 0 ? 'Já cobrado antes: '.$this->money($charged).'.' : null,
            ])),
        ];
    }

    /**
     * Diferença de reajuste: ciclos faturados pelo preço antigo depois da data do reajuste, registrados pelo
     * RentalAdjustmentService ao aplicar cada reajuste, menos o que já foi cobrado como diferença.
     *
     * @return array{kind: string, rental_id: string, number: string, gross: float, already_charged: float, due: float, premises: list<string>}|null
     */
    public function adjustmentDifference(CommercialDocument $rental): ?array
    {
        $entries = collect($rental->metadata['adjustments'] ?? [])
            ->filter(fn ($entry) => is_array($entry) && (float) ($entry['difference'] ?? 0) > 0)
            ->values();

        if ($rental->type !== CommercialDocumentType::Rental || $entries->isEmpty()) {
            return null;
        }

        $gross = round((float) $entries->sum(fn (array $entry) => (float) $entry['difference']), 2);
        $charged = $this->alreadyCharged($rental, FinancialTitleChargeKind::AdjustmentDifference);

        return [
            'kind' => FinancialTitleChargeKind::AdjustmentDifference->value,
            'rental_id' => $rental->id,
            'number' => (string) $rental->number,
            'gross' => $gross,
            'already_charged' => $charged,
            'due' => max(0, round($gross - $charged, 2)),
            'premises' => array_values(array_filter([
                ...$entries->map(fn (array $entry) => 'Reajuste de '.number_format((float) $entry['percent'], 2, ',', '.').'% a partir de '
                    .CarbonImmutable::parse($entry['effective_date'])->format('d/m/Y').': '.(int) ($entry['underbilled_cycles'] ?? 0)
                    .' ciclo(s) faturado(s) pelo preço antigo somando '.$this->money((float) ($entry['billed_at_old_price'] ?? 0))
                    .', diferença de '.$this->money((float) $entry['difference']).'.')->all(),
                $charged > 0 ? 'Já cobrado antes: '.$this->money($charged).'.' : null,
            ])),
        ];
    }

    /**
     * Encerramento antecipado detectado pelos fatos: locação encerrada cuja última devolução física ocorreu antes do término.
     */
    public function detectedTerminationDate(CommercialDocument $rental): ?CarbonImmutable
    {
        return app(RentalAdjustmentService::class)->isClosed($rental) ? $this->lastReturnDate($rental) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function assess(CommercialDocument $rental, FinancialTitleChargeKind $kind, ?CarbonImmutable $terminationDate = null): ?array
    {
        return match ($kind) {
            FinancialTitleChargeKind::LateReturnPenalty => $this->lateReturn($rental),
            FinancialTitleChargeKind::EarlyTerminationPenalty => $this->earlyTermination($rental, $terminationDate),
            FinancialTitleChargeKind::AdjustmentDifference => $this->adjustmentDifference($rental),
        };
    }

    /**
     * Gera o título a receber da multa com o valor calculado aqui e as premissas na observação.
     */
    public function charge(CommercialDocument $rental, FinancialTitleChargeKind $kind, ?CarbonImmutable $terminationDate = null, ?CarbonImmutable $dueDate = null): FinancialTitle
    {
        return DB::transaction(function () use ($rental, $kind, $terminationDate, $dueDate) {
            /** Recarrega travado: o cálculo usa o estado atual (ex.: reajuste aplicado entre a prévia e a confirmação). */
            $rental = CommercialDocument::query()->whereKey($rental->id)->lockForUpdate()->firstOrFail();
            $assessment = $this->assess($rental, $kind, $terminationDate);

            if ($assessment === null || $assessment['due'] <= 0) {
                throw new InvalidArgumentException("Não há {$kind->label()} a cobrar na locação {$rental->number}.");
            }

            $customerId = $rental->parties()->whereIn('role', ['customer', 'client'])->value('partner_id');

            if ($customerId === null) {
                throw new InvalidArgumentException("A locação {$rental->number} não tem cliente para cobrar.");
            }

            $metadata = $rental->metadata ?? [];
            $today = CarbonImmutable::today();

            $title = $this->titles->create([
                'type' => FinancialTitleType::Receivable,
                'charge_kind' => $kind->value,
                'partner_id' => $customerId,
                'commercial_document_id' => $rental->id,
                'payment_method_id' => $metadata['payment_method_id'] ?? null,
                'cost_center_id' => $metadata['cost_center_id'] ?? null,
                'chart_of_account_id' => $metadata['chart_of_account_id'] ?? null,
                'description' => "{$kind->label()} — Locação {$rental->number}",
                'notes' => implode("\n", $assessment['premises']),
                'amount' => $assessment['due'],
                'gross_amount' => $assessment['due'],
                'issue_date' => $today->toDateString(),
                'competence_date' => $today->toDateString(),
                'due_date' => ($dueDate ?? $today)->toDateString(),
            ]);

            activity()
                ->performedOn($rental)
                ->causedBy(auth()->user())
                ->withProperties($assessment + ['financial_title_id' => $title->id])
                ->log("{$kind->label()} cobrada: ".$this->money($assessment['due']));

            return $title;
        });
    }

    public function alreadyCharged(CommercialDocument $rental, FinancialTitleChargeKind $kind): float
    {
        return round((float) FinancialTitle::query()
            ->where('commercial_document_id', $rental->id)
            ->where('charge_kind', $kind->value)
            ->where('status', '!=', 'cancelled')
            ->sum('amount'), 2);
    }

    private function lastReturnDate(CommercialDocument $rental): ?CarbonImmutable
    {
        $last = DB::table('commercial_documents')
            ->where('type', CommercialDocumentType::RentalReturn->value)
            ->where('origin_document_id', $rental->id)
            ->whereIn('status', ['received', 'in_inspection', 'completed'])
            ->whereNull('deleted_at')
            ->max('occurred_at');

        return $last === null ? null : CarbonImmutable::parse($last)->startOfDay();
    }

    private function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }
}
