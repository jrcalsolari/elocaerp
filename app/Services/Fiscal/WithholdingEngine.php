<?php

namespace App\Services\Fiscal;

use App\Enums\LineType;
use App\Models\Branch;
use App\Models\FiscalIn1234WithholdingLine;
use App\Models\Partner;
use App\Support\Fiscal\FiscalRates;
use App\Support\Fiscal\TpEnteGov;

/**
 * Retenções: PCR (IN 459), IN 1234, INSS cessão MO, ISS fonte (LC 116 art. 6º).
 *
 * @see https://www.planalto.gov.br/ccivil_03/leis/2003/l10.833compilado.htm Lei 10.833/2003 arts. 30–31
 * @see https://www.legisweb.com.br/legislacao/?id=350508 SC Cosit 410/2017
 * @see https://www.legisweb.com.br/legislacao/?legislacao=79208 IN RFB 1.234/2012
 */
class WithholdingEngine
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    public function calculate(array $lines, ?Partner $partner, ?Branch $branch, bool $laborAssignment): array
    {
        $result = ['lines' => [], 'total_rate' => 0, 'revenue_code' => null];

        if ($this->isPublicPurchaser($partner)) {
            return $this->calculateIn1234($lines, $partner, $branch, $laborAssignment, $result);
        }

        foreach ($lines as $line) {
            $type = LineType::fromAlias((string) ($line['type'] ?? 'rental'));
            $amount = (float) ($line['amount'] ?? 0);
            $lineLabor = (bool) ($line['labor_assignment'] ?? $laborAssignment);

            if ($type === LineType::Service && ($line['pcr_applicable'] ?? false) && $amount > 0) {
                // Lei 10.833 art. 30 + IN 459 — PCR só na lista; locação pura fica de fora (SC Cosit 410/2017).
                $pcrAmount = round($amount * FiscalRates::PCR_TOTAL / 100, FiscalRates::MONEY_DECIMALS);
                $result['lines'][] = [
                    'line_key' => 'pcr',
                    'revenue_code' => 'PCR',
                    'base' => $amount,
                    'rates' => [
                        'pis' => FiscalRates::PCR_PIS,
                        'cofins' => FiscalRates::PCR_COFINS,
                        'csll' => FiscalRates::PCR_CSLL,
                        'total' => FiscalRates::PCR_TOTAL,
                    ],
                    'amount' => $pcrAmount,
                ];
            }

            if ($type === LineType::LaborAssignment || ($lineLabor && $type === LineType::Service)) {
                $inss = round($amount * FiscalRates::INSS_LABOR_ASSIGNMENT / 100, FiscalRates::MONEY_DECIMALS);
                $result['lines'][] = [
                    'line_key' => 'inss_labor',
                    'revenue_code' => 'INSS',
                    'base' => $amount,
                    'rates' => ['inss' => FiscalRates::INSS_LABOR_ASSIGNMENT, 'total' => FiscalRates::INSS_LABOR_ASSIGNMENT],
                    'amount' => $inss,
                ];
            }

            if ($type === LineType::Service && ($line['withhold_iss'] ?? $partner?->withholds_iss ?? false)) {
                $issRate = (float) ($line['iss_rate'] ?? 5.0);
                $issAmount = round($amount * $issRate / 100, FiscalRates::MONEY_DECIMALS);
                $result['lines'][] = [
                    'line_key' => 'iss_fonte',
                    'revenue_code' => 'ISS',
                    'base' => $amount,
                    'rates' => ['iss' => $issRate, 'total' => $issRate],
                    'amount' => $issAmount,
                ];
            }
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function calculateIn1234(array $lines, ?Partner $partner, ?Branch $branch, bool $laborAssignment, array $result): array
    {
        if ($this->isSimples($branch)) {
            $result['dispensed'] = true;
            $result['dispense_reason'] = 'IN 1234 art. 4º XI — emitente Simples Nacional';

            return $result;
        }

        $rentalAmount = 0.0;
        $serviceAmount = 0.0;
        foreach ($lines as $line) {
            $type = LineType::fromAlias((string) ($line['type'] ?? 'rental'));
            $amount = (float) ($line['amount'] ?? 0);
            if ($type->isTaxableRental()) {
                $rentalAmount += $amount;
            } elseif (in_array($type, [LineType::Service, LineType::LaborAssignment], true)) {
                $serviceAmount += $amount;
            }
        }

        if ($rentalAmount > 0) {
            $catalog = FiscalIn1234WithholdingLine::query()->where('line_key', FiscalRates::IN1234_RENTAL_KEY)->first();
            if ($catalog) {
                $rates = $this->in1234RatesForSphere($partner, $catalog);
                $result['lines'][] = [
                    'line_key' => FiscalRates::IN1234_RENTAL_KEY,
                    'revenue_code' => $catalog->revenue_code,
                    'base' => $rentalAmount,
                    'rates' => $rates,
                    'amount' => round($rentalAmount * $rates['total'] / 100, FiscalRates::MONEY_DECIMALS),
                ];
                $result['revenue_code'] = $catalog->revenue_code;
            }
        }

        if ($serviceAmount > 0 && ! $laborAssignment) {
            $catalog = FiscalIn1234WithholdingLine::query()->where('line_key', FiscalRates::IN1234_GOODS_KEY)->first();
            if ($catalog) {
                $rates = $this->in1234RatesForSphere($partner, $catalog);
                $result['lines'][] = [
                    'line_key' => 'service',
                    'revenue_code' => $catalog->revenue_code,
                    'base' => $serviceAmount,
                    'rates' => $rates,
                    'amount' => round($serviceAmount * $rates['total'] / 100, FiscalRates::MONEY_DECIMALS),
                ];
            }
        }

        return $result;
    }

    /**
     * @return array{ir: float, csll: float, pis: float, cofins: float, total: float}
     */
    private function in1234RatesForSphere(?Partner $partner, FiscalIn1234WithholdingLine $line): array
    {
        $sphere = TpEnteGov::sphereSlug(
            isset($partner->tp_ente_gov) ? (int) $partner->tp_ente_gov : null
        );
        $irOnly = in_array($sphere, ['estado', 'df', 'municipio'], true);

        if ($irOnly) {
            return [
                'ir' => (float) $line->ir_rate,
                'csll' => 0.0,
                'pis' => 0.0,
                'cofins' => 0.0,
                'total' => (float) $line->ir_rate,
            ];
        }

        return [
            'ir' => (float) $line->ir_rate,
            'csll' => (float) $line->csll_rate,
            'pis' => (float) $line->pis_rate,
            'cofins' => (float) $line->cofins_rate,
            'total' => (float) $line->total_rate,
        ];
    }

    public function isPublicPurchaser(?Partner $partner): bool
    {
        if (! $partner) {
            return false;
        }

        return (bool) (
            $partner->is_public_law
            || $partner->is_public_company
            || TpEnteGov::isGovernmentEntity(isset($partner->tp_ente_gov) ? (int) $partner->tp_ente_gov : null)
        );
    }

    private function isSimples(?Branch $branch): bool
    {
        return (bool) ($branch && ($branch->tax_regime === 'simples_nacional' || $branch->simples_hybrid || in_array((int) $branch->crt, [1, 2, 4], true)));
    }
}
