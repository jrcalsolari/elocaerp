<?php

namespace App\Services\Fiscal;

/**
 * Ordem de aplicação art. 7º-A LC 227/2026 quando múltiplos institutos coexistem.
 */
final class Lc227InstituteOrder
{
    /**
     * @param  array<string, mixed>  $reform
     * @return array<string, mixed>
     */
    public function apply(array $reform, float $baseRateFactor = 1.0): array
    {
        $institutes = $this->detectInstitutes($reform);
        if ($institutes === []) {
            return ['factor' => $baseRateFactor, 'applied' => []];
        }

        $factor = $baseRateFactor;
        foreach ($this->orderedKeys() as $key) {
            if (! in_array($key, $institutes, true)) {
                continue;
            }
            $factor = match ($key) {
                'g_red' => $this->applyRed($reform, $factor),
                'g_compra_gov' => $factor,
                'g_trib_regular' => $factor,
                default => $factor,
            };
        }

        return ['factor' => $factor, 'applied' => $institutes];
    }

    /**
     * @param  array<string, mixed>  $reform
     * @return list<string>
     */
    private function detectInstitutes(array $reform): array
    {
        $institutes = [];
        if (! empty($reform['g_red'])) {
            $institutes[] = 'g_red';
        }
        if (! empty($reform['g_compra_gov'])) {
            $institutes[] = 'g_compra_gov';
        }
        if (! empty($reform['g_trib_regular'])) {
            $institutes[] = 'g_trib_regular';
        }
        if (($reform['gov_reducer_percent'] ?? 0) > 0) {
            $institutes[] = 'gov_reducer';
        }

        return $institutes;
    }

    /**
     * @return list<string>
     */
    private function orderedKeys(): array
    {
        return ['g_red', 'gov_reducer', 'g_compra_gov', 'g_trib_regular'];
    }

    /**
     * @param  array<string, mixed>  $reform
     */
    private function applyRed(array $reform, float $factor): float
    {
        $gRed = $reform['g_red'] ?? [];
        $ibsRed = (float) ($gRed['pRedIBS'] ?? 0);
        $cbsRed = (float) ($gRed['pRedCBS'] ?? 0);
        $maxRed = max($ibsRed, $cbsRed);

        return $factor * (1 - $maxRed / 100);
    }
}
