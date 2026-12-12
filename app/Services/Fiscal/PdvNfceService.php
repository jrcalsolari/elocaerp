<?php

namespace App\Services\Fiscal;

/**
 * PDV NFC-e — exceção presencial+dispensa não aplica arts. 472/473 (RN-FAT-42).
 */
class PdvNfceService
{
    public function __construct(
        private readonly TaxEngineService $taxEngine,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculateSale(array $input): array
    {
        $input['presencial_dispensa_licitacao'] = (bool) ($input['presencial_dispensa_licitacao'] ?? true);

        return $this->taxEngine->calculate(array_merge($input, [
            'lines' => $input['lines'] ?? [['type' => 'sale', 'amount' => (float) ($input['base_amount'] ?? 0)]],
        ]));
    }
}
