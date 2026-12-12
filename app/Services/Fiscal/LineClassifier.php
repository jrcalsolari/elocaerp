<?php

namespace App\Services\Fiscal;

use App\Enums\LineType;
use App\Models\CommercialDocument;
use App\Models\FiscalLc116Service;
use App\Models\Product;
use App\Models\ServiceActivity;
use App\Support\Fiscal\FiscalRates;

/**
 * Classifica linhas da fatura (RN-FAT-01/09/19/20/23/41).
 */
class LineClassifier
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     taxable_amount: float,
     *     deposit_amount: float,
     *     unconditional_discount: float,
     *     freight_amount: float
     * }
     */
    public function classify(array $input): array
    {
        $document = $input['commercial_document'] ?? null;
        $document = $document instanceof CommercialDocument ? $document : null;

        if ($document && empty($input['lines'])) {
            $lines = $this->fromDocument($document, $input);
        } else {
            $rawLines = $input['lines'] ?? [['type' => 'rental', 'amount' => (float) ($input['base_amount'] ?? 0)]];
            $lines = array_map(fn (array $line) => $this->normalizeLine($line, $document), $rawLines);
        }

        $unconditionalDiscount = round((float) ($input['unconditional_discount'] ?? $document?->discount ?? 0), FiscalRates::MONEY_DECIMALS);
        $conditionalDiscount = round((float) ($input['conditional_discount'] ?? 0), FiscalRates::MONEY_DECIMALS);
        $freightAmount = round((float) ($input['freight_amount'] ?? $document?->freight_amount ?? 0), FiscalRates::MONEY_DECIMALS);

        $hasFreightLine = collect($lines)->contains(fn (array $line) => $line['type'] === LineType::Freight->value);
        if ($freightAmount > 0 && ! $hasFreightLine) {
            $lines[] = $this->normalizeLine(['type' => LineType::Freight->value, 'amount' => $freightAmount], $document);
            $freightAmount = 0.0;
        }

        $depositFromMeta = (float) ($document?->metadata['deposit_amount'] ?? $input['deposit_amount'] ?? 0);
        $hasDepositLine = collect($lines)->contains(fn (array $line) => $line['type'] === LineType::Deposit->value);
        if ($depositFromMeta > 0 && ! $hasDepositLine) {
            $lines[] = $this->normalizeLine([
                'type' => LineType::Deposit->value,
                'amount' => $depositFromMeta,
                'appropriated' => (bool) ($input['deposit_appropriated'] ?? false),
            ], $document);
        }

        $taxable = 0.0;
        $deposit = 0.0;
        foreach ($lines as $line) {
            $amount = (float) $line['amount'];
            if ($line['type'] === LineType::Deposit->value && ! ($line['appropriated'] ?? false)) {
                $deposit += $amount;

                continue;
            }
            $taxable += $amount;
        }

        $taxable = max(0, round($taxable - $unconditionalDiscount, FiscalRates::MONEY_DECIMALS));

        return [
            'lines' => $lines,
            'taxable_amount' => $taxable,
            'deposit_amount' => round($deposit, FiscalRates::MONEY_DECIMALS),
            'unconditional_discount' => $unconditionalDiscount,
            'conditional_discount' => $conditionalDiscount,
            'freight_amount' => $freightAmount,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function fromDocument(CommercialDocument $document, array $input): array
    {
        $document->loadMissing(['items.product.serviceActivity', 'parties.partner']);
        $partner = $document->parties()->whereIn('role', ['client', 'customer'])->first()?->partner;
        $cycleAmount = isset($input['base_amount']) ? (float) $input['base_amount'] : null;
        $items = $document->items;
        $itemTotal = (float) $items->sum('total');
        $indexation = (float) ($document->metadata['indexation_percent'] ?? $input['indexation_percent'] ?? 0);
        $scale = ($cycleAmount !== null && $itemTotal > 0) ? $cycleAmount / $itemTotal : 1.0;
        if ($indexation > 0) {
            $scale *= (1 + $indexation / 100);
        }
        $usageIbge = $document->metadata['usage_location_ibge'] ?? null;

        if ($items->isEmpty()) {
            return [$this->normalizeLine([
                'type' => 'rental',
                'amount' => $cycleAmount ?? (float) $document->subtotal,
            ], $document)];
        }

        $lines = [];
        foreach ($items as $item) {
            $product = $item->product;
            $amount = round((float) $item->total * $scale, FiscalRates::MONEY_DECIMALS);
            $activity = $product?->serviceActivity;
            $lines[] = $this->normalizeLine([
                'type' => $this->typeFromProduct($product, $document),
                'amount' => $amount,
                'product_id' => $item->product_id,
                'description' => $item->description,
                'lc116_code' => $activity?->service_code,
                'iss_rate' => $product?->iss_rate ?? $activity?->iss_rate,
                'iss_exigibility' => $activity?->iss_exigibility,
                'incidence_ibge' => $usageIbge ?? $activity?->incidence_ibge,
                'taxation_code' => $activity?->taxation_code,
                'nbs_code' => $activity?->nbs_code,
                'pcr_applicable' => $this->pcrApplicable($activity?->service_code),
                'withhold_iss' => (bool) ($partner?->withholds_iss ?? false),
                'ncm' => $product?->ncm?->code,
                'cest' => $product?->cest,
                'origin' => $product?->origin,
                'fci' => $product?->fci,
                'tax_benefit_code' => $product?->tax_benefit_code,
                'used_asset' => (bool) ($item->metadata['used_asset'] ?? $product?->metadata['used_asset'] ?? false),
            ], $document);
        }

        $serviceAmount = (float) ($document->metadata['additional_service_amount'] ?? 0);
        $serviceActivityId = $document->metadata['service_activity_id'] ?? null;
        $lc116 = $document->metadata['lc116_code'] ?? null;
        if ($serviceAmount > 0 && ($serviceActivityId || (is_string($lc116) && $lc116 !== ''))) {
            $activity = $serviceActivityId
                ? ServiceActivity::query()->find($serviceActivityId)
                : ServiceActivity::query()->where('service_code', $lc116)->first();

            $lc116 = $activity?->service_code ?? $lc116;

            $lines[] = $this->normalizeLine([
                'type' => LineType::Service->value,
                'amount' => round($serviceAmount * $scale, FiscalRates::MONEY_DECIMALS),
                'description' => $document->metadata['additional_services'] ?? 'Serviço acessório',
                'lc116_code' => $lc116,
                'iss_rate' => $activity?->iss_rate,
                'iss_exigibility' => $activity?->iss_exigibility,
                'incidence_ibge' => $usageIbge ?? $activity?->incidence_ibge,
                'taxation_code' => $activity?->taxation_code,
                'nbs_code' => $activity?->nbs_code,
                'tp_imunidade' => $activity?->tp_imunidade,
                'n_processo' => $activity?->n_processo,
                'pcr_applicable' => $this->pcrApplicable($lc116),
                'withhold_iss' => (bool) ($partner?->withholds_iss ?? false),
            ], $document);
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function normalizeLine(array $line, ?CommercialDocument $document = null): array
    {
        $type = LineType::fromAlias((string) ($line['type'] ?? 'rental'));
        $lc116 = $line['lc116_code'] ?? $line['service_code'] ?? null;
        $pcr = $line['pcr_applicable'] ?? $this->pcrApplicable(is_string($lc116) ? $lc116 : null);

        return [
            'type' => $type->value,
            'amount' => round((float) ($line['amount'] ?? 0), FiscalRates::MONEY_DECIMALS),
            'product_id' => $line['product_id'] ?? null,
            'description' => $line['description'] ?? null,
            'lc116_code' => $lc116,
            'iss_rate' => $line['iss_rate'] ?? null,
            'iss_exigibility' => $line['iss_exigibility'] ?? null,
            'incidence_ibge' => $line['incidence_ibge'] ?? null,
            'taxation_code' => $line['taxation_code'] ?? null,
            'nbs_code' => $line['nbs_code'] ?? ($type === LineType::RentalMovable ? '120010300' : null),
            'tp_imunidade' => $line['tp_imunidade'] ?? null,
            'n_processo' => $line['n_processo'] ?? null,
            'pcr_applicable' => (bool) $pcr,
            'withhold_iss' => (bool) ($line['withhold_iss'] ?? false),
            'own_asset' => (bool) ($line['own_asset'] ?? true),
            'appropriated' => (bool) ($line['appropriated'] ?? false),
            'ncm' => $line['ncm'] ?? null,
            'cest' => $line['cest'] ?? null,
            'origin' => $line['origin'] ?? null,
            'used_asset' => (bool) ($line['used_asset'] ?? false),
            'labor_assignment' => (bool) ($line['labor_assignment'] ?? $document?->labor_assignment ?? false),
            'c_trib_nac' => $this->resolveCTribNac($type, $lc116),
        ];
    }

    private function typeFromProduct(?Product $product, CommercialDocument $document): string
    {
        if ($product?->is_service) {
            return LineType::Service->value;
        }

        $category = strtolower((string) ($product?->category?->name ?? ''));
        if (str_contains($category, 'imóv') || str_contains($category, 'imovel')) {
            return LineType::RentalRealty->value;
        }

        if ($document->type?->value === 'sale') {
            return LineType::Goods->value;
        }

        return LineType::RentalMovable->value;
    }

    private function resolveCTribNac(LineType $type, mixed $lc116): ?string
    {
        return match ($type) {
            LineType::RentalMovable => FiscalRates::CTRIB_NAC_RENTAL_MOVABLE,
            LineType::RentalRealty => FiscalRates::CTRIB_NAC_RENTAL_REALTY,
            LineType::Service, LineType::LaborAssignment => is_string($lc116) ? $lc116 : null,
            default => null,
        };
    }

    private function pcrApplicable(?string $lc116): bool
    {
        if (! $lc116) {
            return false;
        }

        $service = FiscalLc116Service::query()->where('code', $lc116)->first();

        return (bool) ($service?->pcr_applicable);
    }
}
