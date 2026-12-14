<?php

namespace App\Services\Fiscal;

use App\Enums\CommercialDocumentStatus;
use App\Enums\CommercialDocumentType;
use App\Models\BillingCycle;
use App\Models\CommercialDocument;
use App\Models\FiscalDocument;
use App\Models\ReturnEntry;
use App\Models\Shipment;
use App\Services\Operation\RentalOperationalStatusService;
use App\Services\Organization\TenantSettingService;
use App\Support\Fiscal\BillingCycleSchedule;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class BillingCycleGeneratorService
{
    /**
     * Gera ciclos de faturamento para um documento comercial de locação (RN-FAT-28).
     *
     * @return list<BillingCycle>
     */
    public function generate(CommercialDocument $document, string $frequency = 'monthly'): array
    {
        if (! $document->start_date || ! $document->end_date) {
            return [];
        }

        $existing = $document->billingCycles()->count();
        if ($existing > 0) {
            return $document->billingCycles()->orderBy('cycle_number')->get()->all();
        }

        $start = Carbon::parse($document->start_date);
        $end = Carbon::parse($document->end_date);
        $totalDays = max(1, $start->diffInDays($end));
        $dailyRate = (float) $document->subtotal / $totalDays;

        $cycles = [];
        $cycleNumber = 1;
        $cursor = $start->copy();

        while ($cursor->lt($end)) {
            $periodEnd = match ($frequency) {
                'weekly' => $cursor->copy()->addWeek()->min($end),
                default => $cursor->copy()->addMonth()->min($end),
            };

            $days = max(1, $cursor->diffInDays($periodEnd));
            $amount = round($dailyRate * $days, 2);

            $cycles[] = BillingCycle::query()->create([
                'commercial_document_id' => $document->id,
                'cycle_number' => $cycleNumber,
                'period_start' => $cursor->copy(),
                'period_end' => $periodEnd,
                'due_date' => $periodEnd->copy()->addDays(10),
                'amount' => $amount,
                'status' => 'pending',
            ]);

            $cursor = $periodEnd->copy();
            $cycleNumber++;
        }

        return $cycles;
    }

    /**
     * QA2-COM-080: o modelo de cobrança (RN-REC-06) fica gravado no contrato, em `metadata.billing_model`, na criação.
     * Os recálculos usam o modelo gravado; locação sem modelo gravado segue "datas do contrato" (comportamento antigo).
     */
    public const BILLING_MODEL_METADATA_KEY = 'billing_model';

    /** RN-REC-01: nenhum ciclo de cobrança da locação passa de 30 dias. */
    public const MAX_CYCLE_DAYS = 30;

    /** Trava de segurança: contratos muito longos não geram mais que isto de uma vez. */
    private const MAX_CYCLES = 400;

    /**
     * Gera os ciclos da locação quando ela ainda não tem nenhum (criação, programação da cobrança).
     * Os ciclos seguem o período cobrável (RN-REC-01/06/07, RN-FAT-28): o vencimento informado só liga a cobrança.
     *
     * @param  array<string, mixed>  $metadata
     * @return list<BillingCycle>
     */
    public function generateFromRentalMetadata(CommercialDocument $document, array $metadata): array
    {
        if (empty($metadata['billing_next_due_date'])) {
            return [];
        }

        if ($document->billingCycles()->exists()) {
            return $document->billingCycles()->orderBy('cycle_number')->get()->all();
        }

        return $this->rebuildRentalCycles($document, 'Ciclos de cobrança gerados');
    }

    /**
     * Refaz os ciclos ainda não faturados da locação a partir do período cobrável (decisão de 2026-12-14):
     * ciclos de no máximo 30 dias (ou da frequência escolhida, se menor), o último só com os dias usados,
     * vencimento no dia seguinte ao fim do período. Ciclo faturado ou com título ativo nunca muda (RN-REC-08):
     * o recálculo continua do dia seguinte ao último período já faturado. Ciclo pendente que sobra é apagado
     * (ou cancelado, se já teve título ou documento fiscal estornado).
     *
     * @return list<BillingCycle> ciclos vigentes (não cancelados), em ordem
     */
    public function rebuildRentalCycles(CommercialDocument $document, string $reason = 'Ciclos de cobrança recalculados'): array
    {
        $document = $document->fresh() ?? $document;

        if (! $this->isRebuildable($document)) {
            return $this->activeCycles($document)->all();
        }

        $window = $this->billableWindow($document);

        if ($window === null) {
            return $this->activeCycles($document)->all();
        }

        $metadata = BillingCycleSchedule::resolveMetadata($document->metadata ?? []);
        $cycleDays = self::cycleLengthDays($metadata['billing_frequency']);
        $cycles = $document->billingCycles()->orderBy('cycle_number')->get();
        $locked = $cycles->filter(fn (BillingCycle $cycle) => $this->isLocked($cycle))->values();
        $free = $cycles->filter(fn (BillingCycle $cycle) => $cycle->status === 'pending' && ! $this->isLocked($cycle))->values();

        $coveredUntil = $locked->max(fn (BillingCycle $cycle) => $cycle->period_end?->toDateString());
        $cursor = $window['start'];

        if ($coveredUntil !== null) {
            $cursor = CarbonImmutable::parse($coveredUntil)->addDay()->max($window['start']);
        }

        $periods = $this->slicePeriods($cursor, $window['end'], $cycleDays, max(1, $free->count()));
        $rate = $this->dailyRateFor($document, $window, $cursor, $locked);
        // QA2-COM-079: no "saída até volta" cada dia cobra só a parte (por item e quantidade) que está com o cliente.
        $possession = $window['model'] === TenantSettingService::RENTAL_BILLING_PERIOD_SHIPMENT_RETURN
            ? $this->possessionProfile($document)
            : null;

        $changed = false;
        $maxNumber = (int) ($cycles->max('cycle_number') ?? 0);
        $accumulatedDays = 0;

        foreach ($periods as $index => [$periodStart, $periodEnd]) {
            $days = $this->effectiveDays($possession, $periodStart, $periodEnd);
            $amount = round(round($rate * ($accumulatedDays + $days), 2) - round($rate * $accumulatedDays, 2), 2);
            $accumulatedDays += $days;

            $attributes = [
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'due_date' => $periodEnd->addDay()->toDateString(),
                'amount' => $amount,
            ];

            $existing = $free->get($index);

            if ($existing !== null) {
                $existing->fill($attributes);

                if ($existing->isDirty()) {
                    $existing->save();
                    $changed = true;
                }

                continue;
            }

            BillingCycle::query()->create([
                ...$attributes,
                'commercial_document_id' => $document->id,
                'cycle_number' => ++$maxNumber,
                'status' => 'pending',
            ]);
            $changed = true;
        }

        foreach ($free->slice(count($periods)) as $surplus) {
            $this->discardCycle($surplus);
            $changed = true;
        }

        if ($changed) {
            activity()
                ->performedOn($document)
                ->withProperties([
                    'period_model' => $window['model'],
                    'billable_start' => $window['start']->toDateString(),
                    'billable_end' => $window['end']?->toDateString(),
                    'kept_invoiced_cycles' => $locked->count(),
                ])
                ->log($reason);
        }

        return $this->activeCycles($document)->all();
    }

    /**
     * Período cobrável da locação conforme a configuração da empresa (RN-REC-06/07).
     * Fim nulo = contrato sem data de fim ainda em andamento (ciclos gerados um a um).
     *
     * @return array{model: string, start: CarbonImmutable, end: ?CarbonImmutable}|null
     */
    public function billableWindow(CommercialDocument $document): ?array
    {
        if (! $document->start_date) {
            return null;
        }

        $model = $this->periodModelFor($document);
        $contractStart = CarbonImmutable::parse($document->start_date)->startOfDay();
        $contractEnd = $document->end_date ? CarbonImmutable::parse($document->end_date)->startOfDay() : null;
        $returnedAt = $this->fullReturnDate($document);

        if ($model === TenantSettingService::RENTAL_BILLING_PERIOD_SHIPMENT_RETURN) {
            $firstShipment = Shipment::query()
                ->where('origin_document_id', $document->id)
                ->physicallyDispatched()
                ->min('occurred_at');

            $start = $firstShipment ? CarbonImmutable::parse($firstShipment)->startOfDay() : $contractStart;
            $end = $returnedAt ?? $contractEnd;
        } else {
            $start = $contractStart;
            $end = $contractEnd ?? $returnedAt;
        }

        if ($end !== null && $end->lt($start)) {
            $end = $start;
        }

        return ['model' => $model, 'start' => $start, 'end' => $end];
    }

    /**
     * Modelo de cobrança da locação (QA2-COM-080): o gravado no contrato; sem gravação, "datas do contrato".
     */
    public function periodModelFor(CommercialDocument $document): string
    {
        $stored = ($document->metadata ?? [])[self::BILLING_MODEL_METADATA_KEY] ?? null;

        return in_array($stored, TenantSettingService::rentalBillingPeriodModels(), true)
            ? (string) $stored
            : TenantSettingService::RENTAL_BILLING_PERIOD_CONTRACT;
    }

    /**
     * Modelo a gravar numa locação nova: a configuração da empresa naquele momento.
     */
    public function currentPeriodModel(): string
    {
        return app(TenantSettingService::class)->rentalBillingSettings()['period_model'];
    }

    /**
     * Quanto da locação está com o cliente em cada dia (QA2-COM-079), pelo peso de cada item no valor do contrato.
     * Um item enviado conta do dia do envio até o dia do retorno (inclusive, RN-REC-07). Nulo antes do 1º envio:
     * a projeção cobra a locação inteira. `$excludeReturnId` ignora um retorno (situação antes dele).
     *
     * @return array{unit_shares: array<string, float>, contracted: array<string, float>, shipments: list<array{0: string, 1: string, 2: float}>, returns: list<array{0: string, 1: string, 2: float}>}|null
     */
    public function possessionProfile(CommercialDocument $document, ?string $excludeReturnId = null): ?array
    {
        $shipments = Shipment::query()
            ->where('origin_document_id', $document->id)
            ->physicallyDispatched()
            ->with('items')
            ->get();

        if ($shipments->isEmpty()) {
            return null;
        }

        $items = $document->items()->get(['product_id', 'quantity', 'total']);
        $contracted = [];
        $values = [];

        foreach ($items as $item) {
            $productId = (string) $item->product_id;
            $contracted[$productId] = ($contracted[$productId] ?? 0.0) + (float) $item->quantity;
            $values[$productId] = ($values[$productId] ?? 0.0) + max(0.0, (float) $item->total);
        }

        $valueSum = array_sum($values);
        $quantitySum = array_sum($contracted);
        $unitShares = [];

        foreach ($contracted as $productId => $quantity) {
            if ($quantity <= 0.0) {
                continue;
            }

            $weight = $valueSum > 0.0
                ? $values[$productId] / $valueSum
                : ($quantitySum > 0.0 ? $quantity / $quantitySum : 0.0);
            $unitShares[$productId] = $weight / $quantity;
        }

        $movements = fn (Collection $documents): array => $documents
            ->flatMap(fn ($movement) => $movement->items->map(fn ($item) => [
                CarbonImmutable::parse($movement->occurred_at)->toDateString(),
                (string) $item->product_id,
                (float) $item->quantity,
            ]))
            ->values()
            ->all();

        $returns = ReturnEntry::query()
            ->where('origin_document_id', $document->id)
            ->physicallyReceived()
            ->when($excludeReturnId !== null, fn ($query) => $query->whereKeyNot($excludeReturnId))
            ->with('items')
            ->get();

        return [
            'unit_shares' => $unitShares,
            'contracted' => $contracted,
            'shipments' => $movements($shipments),
            'returns' => $movements($returns),
        ];
    }

    /**
     * Fração da locação com o cliente no dia (0 a 1). Sem perfil (antes do envio), 1.
     *
     * @param  array{unit_shares: array<string, float>, contracted: array<string, float>, shipments: list<array{0: string, 1: string, 2: float}>, returns: list<array{0: string, 1: string, 2: float}>}|null  $profile
     */
    public function possessionFractionOn(?array $profile, CarbonImmutable $day): float
    {
        if ($profile === null) {
            return 1.0;
        }

        $date = $day->toDateString();
        $inPossession = [];

        foreach ($profile['shipments'] as [$shippedOn, $productId, $quantity]) {
            if ($shippedOn <= $date) {
                $inPossession[$productId] = ($inPossession[$productId] ?? 0.0) + $quantity;
            }
        }

        foreach ($profile['returns'] as [$returnedOn, $productId, $quantity]) {
            // O dia do retorno ainda é cobrado (RN-REC-07); a peça sai da cobrança no dia seguinte.
            if ($returnedOn < $date) {
                $inPossession[$productId] = ($inPossession[$productId] ?? 0.0) - $quantity;
            }
        }

        $fraction = 0.0;

        foreach ($profile['unit_shares'] as $productId => $share) {
            $quantity = min((float) ($profile['contracted'][$productId] ?? 0.0), max(0.0, $inPossession[$productId] ?? 0.0));
            $fraction += $share * $quantity;
        }

        return min(1.0, max(0.0, $fraction));
    }

    /**
     * Dias cobrados no período: dias corridos (inclusive) ponderados pelo que estava com o cliente em cada dia.
     *
     * @param  array{unit_shares: array<string, float>, contracted: array<string, float>, shipments: list<array{0: string, 1: string, 2: float}>, returns: list<array{0: string, 1: string, 2: float}>}|null  $profile
     */
    public function effectiveDays(?array $profile, CarbonImmutable $start, CarbonImmutable $end): float
    {
        if ($end->lt($start)) {
            return 0.0;
        }

        if ($profile === null) {
            return (float) ($start->diffInDays($end) + 1);
        }

        $total = 0.0;

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $total += $this->possessionFractionOn($profile, $day);
        }

        return $total;
    }

    /**
     * Ciclos que já viraram cobrança (faturados/baixados ou com título ativo), em ordem.
     *
     * @return Collection<int, BillingCycle>
     */
    public function lockedCycles(CommercialDocument $document): Collection
    {
        return $document->billingCycles()
            ->orderBy('cycle_number')
            ->get()
            ->filter(fn (BillingCycle $cycle) => $this->isLocked($cycle))
            ->values();
    }

    /**
     * Dias de um ciclo: a frequência escolhida, nunca mais que 30 (RN-REC-01).
     */
    public static function cycleLengthDays(string $frequency): int
    {
        return min(self::MAX_CYCLE_DAYS, match ($frequency) {
            '1 day' => 1,
            '7 days' => 7,
            '15 days' => 15,
            '20 days' => 20,
            default => self::MAX_CYCLE_DAYS,
        });
    }

    /**
     * Valor diário do contrato: total ÷ dias da vigência (contagem inclusiva). Sem data de fim, o total vale 30 dias.
     */
    public function contractDailyRate(CommercialDocument $document): float
    {
        $total = (float) $document->total;

        if (! $document->start_date || ! $document->end_date) {
            return $total / self::MAX_CYCLE_DAYS;
        }

        $days = CarbonImmutable::parse($document->start_date)->startOfDay()
            ->diffInDays(CarbonImmutable::parse($document->end_date)->startOfDay()) + 1;

        return $total / max(1, $days);
    }

    /**
     * Cria o próximo ciclo de uma locação sem data de fim (os contratos com fim já nascem com todos os ciclos).
     */
    public function appendNextCycle(CommercialDocument $document): ?BillingCycle
    {
        $metadata = BillingCycleSchedule::resolveMetadata($document->metadata ?? []);
        $existingCount = $document->billingCycles()->count();

        if (! BillingCycleSchedule::canCreateAnotherCycle($document, $metadata, $existingCount)) {
            return null;
        }

        $window = $this->billableWindow($document);

        if ($window === null || $window['end'] !== null) {
            return null;
        }

        $lastCycle = $this->activeCycles($document)->last();

        if (! $lastCycle?->period_end) {
            return null;
        }

        $periodStart = CarbonImmutable::parse($lastCycle->period_end)->addDay();
        $days = self::cycleLengthDays($metadata['billing_frequency']);
        $periodEnd = $periodStart->addDays($days - 1);

        if ($metadata['billing_repeat_mode'] === 'until_date' && $metadata['billing_repeat_until']) {
            if ($periodEnd->addDay()->gt(CarbonImmutable::parse($metadata['billing_repeat_until'])->startOfDay())) {
                return null;
            }
        }

        $rate = $this->contractDailyRate($document);

        return BillingCycle::query()->create([
            'commercial_document_id' => $document->id,
            'cycle_number' => (int) $document->billingCycles()->max('cycle_number') + 1,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'due_date' => $periodEnd->addDay()->toDateString(),
            'amount' => round($rate * $days, 2),
            'status' => 'pending',
        ]);
    }

    private function isRebuildable(CommercialDocument $document): bool
    {
        if ($document->type !== CommercialDocumentType::Rental) {
            return false;
        }

        $status = $document->status instanceof CommercialDocumentStatus ? $document->status->value : (string) $document->status;

        if (in_array($status, ['cancelled', 'reversed'], true)) {
            return false;
        }

        if (($document->metadata['operation_type'] ?? 'rental') !== 'rental') {
            return false;
        }

        return ! empty($document->metadata['billing_next_due_date']) || $document->billingCycles()->exists();
    }

    /**
     * Ciclo que já virou cobrança: faturado/baixado ou com título ativo. Esse não muda mais.
     */
    private function isLocked(BillingCycle $cycle): bool
    {
        if ($cycle->status === 'cancelled') {
            return false;
        }

        if ($cycle->status !== 'pending') {
            return true;
        }

        return $cycle->financialTitles()->where('status', '!=', 'cancelled')->exists();
    }

    private function discardCycle(BillingCycle $cycle): void
    {
        $hasHistory = $cycle->financialTitles()->exists()
            || FiscalDocument::query()->where('billing_cycle_id', $cycle->id)->exists();

        if ($hasHistory) {
            $cycle->update(['status' => 'cancelled']);

            return;
        }

        $cycle->delete();
    }

    /**
     * @return Collection<int, BillingCycle>
     */
    private function activeCycles(CommercialDocument $document): Collection
    {
        return $document->billingCycles()
            ->where('status', '!=', 'cancelled')
            ->orderBy('cycle_number')
            ->get()
            ->values();
    }

    /**
     * Fatias de no máximo $cycleDays dias de $start a $end (inclusive). Sem fim: $openCount fatias cheias.
     *
     * @return list<array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private function slicePeriods(CarbonImmutable $start, ?CarbonImmutable $end, int $cycleDays, int $openCount): array
    {
        $periods = [];
        $cursor = $start;

        while (count($periods) < self::MAX_CYCLES) {
            if ($end !== null && $cursor->gt($end)) {
                break;
            }

            if ($end === null && count($periods) >= $openCount) {
                break;
            }

            $periodEnd = $cursor->addDays($cycleDays - 1);

            if ($end !== null && $periodEnd->gt($end)) {
                $periodEnd = $end;
            }

            $periods[] = [$cursor, $periodEnd];
            $cursor = $periodEnd->addDay();
        }

        return $periods;
    }

    /**
     * Valor por dia dos ciclos a (re)gerar. Datas do contrato: o que falta cobrar do total, rateado pelos dias
     * que faltam (com nada faturado, é o valor diário do contrato e os ciclos somam o total exato).
     * Saída até volta (ou contrato sem fim): o valor diário do contrato vezes os dias usados.
     *
     * @param  array{model: string, start: CarbonImmutable, end: ?CarbonImmutable}  $window
     * @param  Collection<int, BillingCycle>  $locked
     */
    private function dailyRateFor(CommercialDocument $document, array $window, CarbonImmutable $cursor, Collection $locked): float
    {
        $dailyRate = $this->contractDailyRate($document);

        if ($window['model'] !== TenantSettingService::RENTAL_BILLING_PERIOD_CONTRACT
            || $window['end'] === null
            || ! $document->end_date
            || $cursor->gt($window['end'])) {
            return $dailyRate;
        }

        if ($locked->isEmpty()) {
            return $dailyRate;
        }

        $remainingDays = $cursor->diffInDays($window['end']) + 1;
        $remainingValue = max(0.0, (float) $document->total - (float) $locked->sum('amount'));

        return $remainingValue / max(1, $remainingDays);
    }

    /**
     * Data do último retorno quando tudo o que saiu já voltou (nada em posse do cliente); senão nulo.
     */
    private function fullReturnDate(CommercialDocument $document): ?CarbonImmutable
    {
        $progress = app(RentalOperationalStatusService::class)->progress($document);

        if ((float) $progress['shipped'] <= 0.0001 || (float) $progress['in_possession'] > 0.0001) {
            return null;
        }

        $lastReturn = ReturnEntry::query()
            ->where('origin_document_id', $document->id)
            ->physicallyReceived()
            ->max('occurred_at');

        return $lastReturn ? CarbonImmutable::parse($lastReturn)->startOfDay() : null;
    }
}
