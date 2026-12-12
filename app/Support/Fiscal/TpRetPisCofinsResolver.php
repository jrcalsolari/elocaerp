<?php

namespace App\Support\Fiscal;

/**
 * Mapeia retenções federais para tpRetPisCofins NT 007 (códigos 0, 3–9).
 *
 * @see https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc/nt-007-se-cgnfse-v1-0.pdf
 */
final class TpRetPisCofinsResolver
{
    private const THRESHOLD = 0.001;

    public static function resolve(float $vRetPis, float $vRetCofins, float $vRetCsll): string
    {
        $pis = $vRetPis > self::THRESHOLD;
        $cofins = $vRetCofins > self::THRESHOLD;
        $csll = $vRetCsll > self::THRESHOLD;

        return match (true) {
            ! $pis && ! $cofins && ! $csll => '0',
            $pis && $cofins && $csll => '3',
            $pis && $cofins && ! $csll => '4',
            $pis && ! $cofins && ! $csll => '5',
            ! $pis && $cofins && ! $csll => '6',
            ! $pis && $cofins && $csll => '7',
            ! $pis && ! $cofins && $csll => '8',
            $pis && ! $cofins && $csll => '9',
            default => '0',
        };
    }

    /**
     * NT 007 — retenções consolidadas em vRetCSLL na DPS.
     */
    public static function consolidatedRetAmount(float $vRetPis, float $vRetCofins, float $vRetCsll): float
    {
        return FiscalRounding::money($vRetPis + $vRetCofins + $vRetCsll);
    }
}
