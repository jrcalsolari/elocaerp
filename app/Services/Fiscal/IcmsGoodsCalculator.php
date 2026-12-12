<?php

namespace App\Services\Fiscal;

use App\Models\FiscalInterstateRate;
use App\Models\TaxGroup;
use App\Support\Fiscal\FiscalRounding;
use App\Support\Fiscal\IcmsRuleResolver;

/**
 * ICMS de mercadoria (venda de peça/usado/PDV). Isolado da fatura de aluguel.
 *
 * @see https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp87.htm LC 87/1996
 * DIFAL: EC 87/2015 + convênios CONFAZ.
 */
class IcmsGoodsCalculator
{
    /**
     * @return array<string, mixed>
     */
    public function calculate(
        float $baseAmount,
        ?TaxGroup $taxGroup,
        string $stateCode,
        ?string $originState,
        bool $isFinalConsumer = false,
        ?int $indIeDest = null,
        ?string $ncm = null,
        ?string $cest = null,
        ?string $productOrigin = null,
        ?string $branchId = null,
        ?string $operationNatureId = null,
    ): array {
        $rule = IcmsRuleResolver::resolve($taxGroup, $stateCode, $branchId, $operationNatureId);

        $rate = (float) ($rule?->rate_percent ?? 0);
        $reduction = (float) ($rule?->bc_reduction_percent ?? 0);
        $operationBase = FiscalRounding::money($baseAmount * (1 - $reduction / 100));
        $insideBase = $rate > 0
            ? FiscalRounding::money($operationBase / (1 - $rate / 100))
            : $operationBase;
        // NF-e (CST tributado) usa base por fora: vBC = valor da operação e vICMS = vBC × alíquota.
        // A base "por dentro" fica só no DIFAL/ST, onde a legislação a exige.
        $icms = $rate > 0 ? FiscalRounding::money($operationBase * $rate / 100) : 0.0;

        $fcpRate = (float) ($rule?->fcp_rate ?? 0);
        $fcp = FiscalRounding::money($insideBase * $fcpRate / 100);

        $st = $this->calculateSt($insideBase, $icms, $rule);
        $difalBcMode = (string) ($rule?->difal_bc_mode ?? 'unica');
        $difal = $this->calculateDifal($operationBase, $insideBase, $icms, $rate, $originState, $stateCode, $isFinalConsumer, $indIeDest, $rule, $fcpRate, $difalBcMode);

        $cst = $rule?->cst ?? '00';
        if ($cst === '51') {
            $deferral = (float) ($rule?->deferral_percent ?? 0);
            if ($deferral > 0) {
                $icms = FiscalRounding::money($icms * (1 - $deferral / 100));
            }
        }

        return [
            'cst' => $cst,
            'origin' => $productOrigin ?? $rule?->origin,
            'base' => $operationBase,
            'rate' => $rate,
            'amount' => $icms,
            'bc_reduction_percent' => $reduction,
            'fcp' => ['rate' => $fcpRate, 'amount' => $fcp],
            'st' => $st,
            'difal' => $difal,
            'ncm' => $ncm,
            'cest' => $cest,
            'difal_bc_mode' => $difalBcMode,
        ];
    }

    /**
     * @return array{base: float, mva: float, rate: float, amount: float, fcp_st: float}
     */
    private function calculateSt(float $base, float $ownIcms, mixed $rule): array
    {
        $mva = (float) ($rule?->st_mva_percent ?? 0);
        $stRate = (float) ($rule?->st_rate ?? 0);
        $stBase = $mva > 0 ? FiscalRounding::money($base * (1 + $mva / 100)) : 0.0;
        $stGross = $stRate > 0 && $stBase > 0
            ? FiscalRounding::money($stBase * $stRate / 100)
            : 0.0;
        $stAmount = max(0.0, FiscalRounding::money($stGross - $ownIcms));
        $fcpSt = FiscalRounding::money($stBase * ((float) ($rule?->fcp_st_rate ?? 0)) / 100);

        return [
            'base' => $stBase,
            'mva' => $mva,
            'rate' => $stRate,
            'amount' => $stAmount,
            'fcp_st' => $fcpSt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calculateDifal(
        float $base,
        float $insideBase,
        float $ownIcms,
        float $internalRate,
        ?string $originState,
        string $destState,
        bool $isFinalConsumer,
        ?int $indIeDest,
        mixed $rule,
        float $fcpRate,
        string $difalBcMode,
    ): array {
        $origin = strtoupper((string) $originState);
        $dest = strtoupper($destState);
        $interstate = $origin !== '' && $origin !== $dest;
        $nonTaxpayer = in_array($indIeDest, [2, 9], true);
        $applicable = $interstate && ($isFinalConsumer || $nonTaxpayer) && $internalRate > 0;

        $interstateRate = $this->resolveInterstateRate($rule, $origin, $dest);

        $difalBase = $difalBcMode === 'dupla' && $internalRate > 0
            ? FiscalRounding::money(max(0, $base - $ownIcms) / (1 - $internalRate / 100))
            : $insideBase;

        $difalTotal = $applicable
            ? FiscalRounding::money($difalBase * max(0, $internalRate - $interstateRate) / 100)
            : 0.0;

        $partilhaDestino = 100.0;
        $vDest = FiscalRounding::money($difalTotal * $partilhaDestino / 100);
        $vRemet = FiscalRounding::money($difalTotal - $vDest);

        $vBcFcpDest = $applicable && $fcpRate > 0 && ($internalRate + $fcpRate) < 100
            ? FiscalRounding::money($base / (1 - ($internalRate + $fcpRate) / 100))
            : 0.0;
        $vFcpDest = $fcpRate > 0 && $applicable
            ? FiscalRounding::money($vBcFcpDest * $fcpRate / 100)
            : 0.0;

        return [
            'internal_rate' => $internalRate,
            'interstate_rate' => $interstateRate,
            'amount' => $difalTotal,
            'applicable' => $applicable,
            'base' => $difalBase,
            'difal_bc_mode' => $difalBcMode,
            'pICMSInterPartilha' => $partilhaDestino,
            'vICMSUFDest' => $vDest,
            'vICMSUFRemet' => $vRemet,
            'pFCPUFDest' => $fcpRate,
            'vBCFCPUFDest' => $vBcFcpDest,
            'vFCPUFDest' => $vFcpDest,
        ];
    }

    private function resolveInterstateRate(mixed $rule, string $origin, string $dest): float
    {
        unset($rule);

        return $this->defaultInterstateRate($origin, $dest);
    }

    private function defaultInterstateRate(string $origin, string $dest): float
    {
        $catalog = FiscalInterstateRate::query()
            ->where('origin_state', strtoupper($origin))
            ->where('dest_state', strtoupper($dest))
            ->where('active', true)
            ->value('rate_percent');

        if ($catalog !== null && (float) $catalog > 0) {
            return (float) $catalog;
        }

        $northNortheast = ['AC', 'AL', 'AM', 'AP', 'BA', 'CE', 'MA', 'PA', 'PB', 'PE', 'PI', 'RN', 'RO', 'RR', 'SE', 'TO'];
        $originSouthEast = ! in_array($origin, $northNortheast, true);
        $destNorth = in_array($dest, $northNortheast, true);

        return $originSouthEast && $destNorth ? 7.0 : 12.0;
    }
}
