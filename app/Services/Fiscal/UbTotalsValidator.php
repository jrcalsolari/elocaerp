<?php

namespace App\Services\Fiscal;

use App\Support\Fiscal\FiscalRounding;
use Illuminate\Validation\ValidationException;

/**
 * Valida totais UB (regra 1115) — vIBS + vCBS coerentes com IBSCBSTot.
 */
final class UbTotalsValidator
{
    private const TOLERANCE = 0.01;

    /**
     * @param  array<string, mixed>  $taxResult
     */
    public function assertValid(array $taxResult): void
    {
        $errors = $this->violations($taxResult);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  array<string, mixed>  $taxResult
     * @return array<string, string>
     */
    public function violations(array $taxResult): array
    {
        $reform = $taxResult['reform'] ?? [];
        if ($reform === [] || ($reform['skip_das'] ?? false)) {
            return [];
        }

        $errors = [];
        $vBc = (float) ($reform['cbs']['base'] ?? 0);
        $vCbs = (float) ($reform['cbs']['amount'] ?? 0);
        $vIbsUf = (float) ($reform['ibs_state']['amount'] ?? 0);
        $vIbsMun = (float) ($reform['ibs_municipal']['amount'] ?? 0);
        $vIbs = FiscalRounding::money($vIbsUf + $vIbsMun);
        $computedTotal = FiscalRounding::money($vCbs + $vIbs);
        $declaredTotal = (float) ($reform['total'] ?? 0);

        if (abs($computedTotal - $declaredTotal) > self::TOLERANCE) {
            $errors['reform.total'] = sprintf(
                'Totais IBS/CBS inconsistentes (regra 1115): declarado %.2f, calculado %.2f.',
                $declaredTotal,
                $computedTotal,
            );
        }

        if ($vBc > 0) {
            $lineTotal = $this->sumLineReform($taxResult);
            if ($lineTotal > 0 && abs($lineTotal - $computedTotal) > self::TOLERANCE) {
                $errors['reform.line_total'] = sprintf(
                    'Soma dos tributos por linha (%.2f) difere do total UB (%.2f).',
                    $lineTotal,
                    $computedTotal,
                );
            }
        }

        return $errors;
    }

    /**
     * @param  array<string, mixed>  $taxResult
     */
    private function sumLineReform(array $taxResult): float
    {
        $lines = $taxResult['reform']['line_amounts'] ?? [];
        if ($lines === []) {
            return 0.0;
        }

        return FiscalRounding::money(array_sum(array_map('floatval', $lines)));
    }
}
