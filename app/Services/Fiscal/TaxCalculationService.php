<?php

namespace App\Services\Fiscal;

use App\Models\OperationNature;
use App\Models\Product;
use App\Models\TaxGroup;

class TaxCalculationService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
    ) {}

    public function resolveTaxGroup(?Product $product = null, ?OperationNature $operationNature = null): ?TaxGroup
    {
        if ($operationNature?->tax_group_id) {
            return $operationNature->taxGroup;
        }

        if ($product?->default_tax_group_id) {
            return $product->defaultTaxGroup;
        }

        return TaxGroup::query()->where('is_default', true)->where('active', true)->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function calculate(array $data): array
    {
        $result = $this->taxEngine->calculate($data);

        return array_merge($result, [
            'tax_group_id' => $result['tax_group']['id'] ?? null,
            'icms_rate' => $result['legacy']['icms']['rate'] ?? 0,
            'icms_amount' => $result['legacy']['icms']['amount'] ?? 0,
            'total_taxes' => $result['tax_amount'] ?? 0,
        ]);
    }
}
