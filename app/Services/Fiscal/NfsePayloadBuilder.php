<?php

namespace App\Services\Fiscal;

use App\Enums\LineType;
use App\Models\Branch;
use App\Models\Partner;
use App\Support\Fiscal\FiscalRates;
use App\Support\Fiscal\FiscalRounding;
use App\Support\Fiscal\TpRetPisCofinsResolver;

/**
 * Monta blocos oficiais da DPS NFS-e nacional (NT 004 + NT 007).
 *
 * @see https://www.gov.br/nfse/pt-br/biblioteca/documentacao-tecnica/rtc
 */
class NfsePayloadBuilder
{
    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $legacy
     * @param  array<string, mixed>  $withholdings
     * @return array<string, mixed>
     */
    public function build(
        array $lines,
        array $legacy,
        array $withholdings,
        ?Branch $branch,
        ?Partner $partner,
        float $vServ,
        float $vDesc,
        ?string $primaryCTribNac,
    ): array {
        $tribMunLines = $this->buildTribMunLines($lines, $legacy, $branch, $partner, $vServ, $vDesc);
        $primaryTribMun = $this->primaryTribMun($tribMunLines, $primaryCTribNac);
        $tribFedLines = $this->buildTribFedLines($lines, $legacy, $withholdings, $vServ, $vDesc);

        return [
            'tribMun' => $primaryTribMun,
            'tribMunLines' => $tribMunLines,
            'tribFedLines' => $tribFedLines,
            'tribFed' => $this->aggregateTribFed($tribFedLines, $legacy),
            'regTrib' => $this->regTrib($branch),
            'totTrib' => $this->totTrib($legacy, $branch, $vServ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function buildTribMunLines(
        array $lines,
        array $legacy,
        ?Branch $branch,
        ?Partner $partner,
        float $vServ,
        float $vDesc,
    ): array {
        $nfseLines = $this->nfseRelevantLines($lines);

        if ($nfseLines === []) {
            $nfseLines = $lines;
        }

        $lineTotal = max(0.01, array_sum(array_map(fn (array $l) => (float) ($l['amount'] ?? 0), $nfseLines)));
        $discountShare = min($vDesc, $lineTotal);

        return array_map(function (array $line) use ($legacy, $branch, $partner, $lineTotal, $discountShare) {
            $lineAmount = (float) ($line['amount'] ?? 0);
            $lineDiscount = FiscalRounding::money($discountShare * ($lineAmount / $lineTotal));

            return $this->tribMunForLine($line, $legacy, $branch, $partner, $lineAmount, $lineDiscount);
        }, $nfseLines);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function buildTribFedLines(
        array $lines,
        array $legacy,
        array $withholdings,
        float $vServ,
        float $vDesc,
    ): array {
        $nfseLines = $this->nfseRelevantLines($lines);
        if ($nfseLines === []) {
            $nfseLines = $lines;
        }

        $pis = $legacy['pis'] ?? [];
        $cofins = $legacy['cofins'] ?? [];
        $pisRate = (float) ($pis['rate'] ?? 0);
        $cofinsRate = (float) ($cofins['rate'] ?? 0);
        $pisCst = $pis['cst'] ?? '01';

        $lineTotal = max(0.01, array_sum(array_map(fn (array $l) => (float) ($l['amount'] ?? 0), $nfseLines)));
        $discountShare = min($vDesc, $lineTotal);

        return array_map(function (array $line) use ($withholdings, $pis, $cofins, $pisRate, $cofinsRate, $pisCst, $lineTotal, $discountShare) {
            $lineAmount = (float) ($line['amount'] ?? 0);
            $share = $lineAmount / $lineTotal;
            $lineDiscount = FiscalRounding::money($discountShare * $share);
            $issAmount = $this->issAmountForLine($line, $lineAmount, $lineDiscount);
            $pisAmount = FiscalRounding::money((float) ($pis['amount'] ?? 0) * $share);
            $cofinsAmount = FiscalRounding::money((float) ($cofins['amount'] ?? 0) * $share);

            $vBC = max(0, FiscalRounding::money($lineAmount - $lineDiscount - $issAmount - $pisAmount - $cofinsAmount));
            $vPis = FiscalRounding::money($vBC * $pisRate / 100);
            $vCofins = FiscalRounding::money($vBC * $cofinsRate / 100);

            [$vRetPis, $vRetCofins, $vRetCsll] = $this->withholdingForLine($line, $withholdings);

            return $this->tribFedBlock(
                $pisCst,
                $vBC,
                $pisRate,
                $cofinsRate,
                $vPis,
                $vCofins,
                $vRetPis,
                $vRetCofins,
                $vRetCsll,
                $line['c_trib_nac'] ?? $line['lc116_code'] ?? null,
            );
        }, $nfseLines);
    }

    /**
     * @param  list<array<string, mixed>>  $tribFedLines
     * @param  array<string, mixed>  $legacy
     * @return array<string, mixed>
     */
    private function aggregateTribFed(array $tribFedLines, array $legacy): array
    {
        if ($tribFedLines === []) {
            return $this->emptyTribFed($legacy);
        }

        if (count($tribFedLines) === 1) {
            return $tribFedLines[0];
        }

        $vBC = 0.0;
        $vPis = 0.0;
        $vCofins = 0.0;
        $vRetPis = 0.0;
        $vRetCofins = 0.0;
        $vRetCsll = 0.0;

        foreach ($tribFedLines as $row) {
            $vBC += (float) ($row['vBCPisCofins'] ?? 0);
            $vPis += (float) ($row['vPis'] ?? 0);
            $vCofins += (float) ($row['vCofins'] ?? 0);
            $vRetPis += (float) ($row['vRetPis'] ?? 0);
            $vRetCofins += (float) ($row['vRetCofins'] ?? 0);
            $vRetCsll += (float) ($row['vRetCSLL'] ?? 0);
        }

        $pis = $legacy['pis'] ?? [];
        $cofins = $legacy['cofins'] ?? [];

        return $this->tribFedBlock(
            $pis['cst'] ?? '01',
            FiscalRounding::money($vBC),
            (float) ($pis['rate'] ?? 0),
            (float) ($cofins['rate'] ?? 0),
            FiscalRounding::money($vPis),
            FiscalRounding::money($vCofins),
            FiscalRounding::money($vRetPis),
            FiscalRounding::money($vRetCofins),
            FiscalRounding::money($vRetCsll),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function tribFedBlock(
        string $cst,
        float $vBC,
        float $pisRate,
        float $cofinsRate,
        float $vPis,
        float $vCofins,
        float $vRetPis,
        float $vRetCofins,
        float $vRetCsll,
        ?string $lineKey = null,
    ): array {
        $tpRet = TpRetPisCofinsResolver::resolve($vRetPis, $vRetCofins, $vRetCsll);

        $block = [
            'CST' => $cst,
            'vBCPisCofins' => $vBC,
            'pAliqPis' => $pisRate,
            'pAliqCofins' => $cofinsRate,
            'vPis' => $vPis,
            'vCofins' => $vCofins,
            'tpRetPisCofins' => $tpRet,
            'vRetPis' => FiscalRounding::money($vRetPis),
            'vRetCofins' => FiscalRounding::money($vRetCofins),
            'vRetCSLL' => TpRetPisCofinsResolver::consolidatedRetAmount($vRetPis, $vRetCofins, $vRetCsll),
        ];

        if ($lineKey !== null) {
            $block['cTribNac'] = $lineKey;
        }

        return $block;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private function issAmountForLine(array $line, float $lineAmount, float $lineDiscount): float
    {
        $type = LineType::fromAlias((string) ($line['type'] ?? ''));
        if ($type !== LineType::Service && $type !== LineType::LaborAssignment) {
            return 0.0;
        }

        $exig = (string) ($line['iss_exigibility'] ?? '1');
        if ($this->mapTribIssqn($exig) !== '1') {
            return 0.0;
        }

        $issRate = (float) ($line['iss_rate'] ?? 5.0);
        $vBC = max(0, FiscalRounding::money($lineAmount - $lineDiscount));

        return FiscalRounding::money($vBC * $issRate / 100);
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $withholdings
     * @return array{0: float, 1: float, 2: float}
     */
    private function withholdingForLine(array $line, array $withholdings): array
    {
        $lineAmount = (float) ($line['amount'] ?? 0);
        $vRetPis = 0.0;
        $vRetCofins = 0.0;
        $vRetCsll = 0.0;

        foreach ($withholdings['lines'] ?? [] as $row) {
            $base = (float) ($row['base'] ?? 0);
            if (abs($base - $lineAmount) > FiscalRates::SEFAZ_TOLERANCE && $base > 0) {
                continue;
            }

            $rates = $row['rates'] ?? [];
            $lineKey = (string) ($row['line_key'] ?? '');
            $revenueCode = (string) ($row['revenue_code'] ?? '');

            if ($lineKey === 'pcr' || $revenueCode === FiscalRates::IN1234_RENTAL_CODE || $revenueCode === '6190') {
                $vRetPis += FiscalRounding::money($base * (float) ($rates['pis'] ?? 0) / 100);
                $vRetCofins += FiscalRounding::money($base * (float) ($rates['cofins'] ?? 0) / 100);
                $vRetCsll += FiscalRounding::money($base * (float) ($rates['csll'] ?? 0) / 100);
            }
        }

        return [$vRetPis, $vRetCofins, $vRetCsll];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function nfseRelevantLines(array $lines): array
    {
        return array_values(array_filter(
            $lines,
            fn (array $line) => in_array(
                LineType::fromAlias((string) ($line['type'] ?? '')),
                [LineType::RentalMovable, LineType::RentalRealty, LineType::Service, LineType::LaborAssignment],
                true,
            ),
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $tribMunLines
     * @return array<string, mixed>
     */
    private function primaryTribMun(array $tribMunLines, ?string $primaryCTribNac): array
    {
        foreach ($tribMunLines as $row) {
            if (($row['cTribNac'] ?? null) === $primaryCTribNac) {
                return $row;
            }
        }

        return $tribMunLines[0] ?? $this->emptyTribMun();
    }

    /**
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $legacy
     * @return array<string, mixed>
     */
    private function tribMunForLine(
        array $line,
        array $legacy,
        ?Branch $branch,
        ?Partner $partner,
        float $lineAmount,
        float $lineDiscount,
    ): array {
        $type = LineType::fromAlias((string) ($line['type'] ?? ''));
        $cLocEmi = (string) ($branch?->ibge_code ?? $branch?->address['ibge_code'] ?? '');
        $cLocPrestacao = (string) ($line['incidence_ibge'] ?? $line['c_loc_prestacao'] ?? $cLocEmi);
        $cLocIncid = $cLocPrestacao ?: $cLocEmi;
        $withholds = (bool) ($line['withhold_iss'] ?? $partner?->withholds_iss ?? false);
        $rentalPolicy = $branch?->rental_iss_policy ?? 'nao_incidencia';
        $exig = (string) ($line['iss_exigibility'] ?? '1');

        if (in_array($type, [LineType::RentalMovable, LineType::RentalRealty], true)) {
            $isNonIncidence = $rentalPolicy === 'nao_incidencia';

            return [
                'cTribNac' => $line['c_trib_nac'] ?? ($type === LineType::RentalRealty
                    ? FiscalRates::CTRIB_NAC_RENTAL_REALTY
                    : FiscalRates::CTRIB_NAC_RENTAL_MOVABLE),
                'cTribMun' => $line['taxation_code'] ?? null,
                'cNBS' => $line['nbs_code'] ?? null,
                'tribISSQN' => $isNonIncidence ? '4' : '1',
                'exigISSQN' => $isNonIncidence ? '2' : $exig,
                'tpRetISSQN' => '1',
                'cLocEmi' => $cLocEmi ?: null,
                'cLocPrestacao' => $cLocPrestacao ?: null,
                'cLocIncid' => $cLocIncid ?: null,
                'tpImunidade' => $exig === '5' ? ($line['tp_imunidade'] ?? null) : null,
                'nProcesso' => in_array($exig, ['6', '7'], true) ? ($line['n_processo'] ?? null) : null,
                'vBC' => $isNonIncidence ? 0.0 : max(0, FiscalRounding::money($lineAmount - $lineDiscount)),
                'pAliq' => $isNonIncidence ? 0.0 : (float) ($line['iss_rate'] ?? 0),
                'vISSQN' => 0.0,
                'vISSRet' => 0.0,
            ];
        }

        if ($type === LineType::Service || $type === LineType::LaborAssignment) {
            $issRate = (float) ($line['iss_rate'] ?? 5.0);
            $vBC = max(0, FiscalRounding::money($lineAmount - $lineDiscount));
            $tribIssqn = $this->mapTribIssqn($exig);
            $vISSQN = $tribIssqn === '1'
                ? FiscalRounding::money($vBC * $issRate / 100)
                : 0.0;

            return [
                'cTribNac' => $line['c_trib_nac'] ?? $line['lc116_code'] ?? null,
                'cTribMun' => $line['taxation_code'] ?? null,
                'cNBS' => $line['nbs_code'] ?? null,
                'tribISSQN' => $tribIssqn,
                'exigISSQN' => $exig,
                'tpRetISSQN' => $withholds ? '2' : '1',
                'cLocEmi' => $cLocEmi ?: null,
                'cLocPrestacao' => $cLocPrestacao ?: null,
                'cLocIncid' => $cLocIncid ?: null,
                'tpImunidade' => $exig === '5' ? ($line['tp_imunidade'] ?? null) : null,
                'nProcesso' => in_array($exig, ['6', '7'], true) ? ($line['n_processo'] ?? null) : null,
                'vBC' => $vBC,
                'pAliq' => $issRate,
                'vISSQN' => $vISSQN,
                'vISSRet' => $withholds ? $vISSQN : 0.0,
            ];
        }

        return $this->emptyTribMun();
    }

    private function mapTribIssqn(string $exigISSQN): string
    {
        return match ($exigISSQN) {
            '2' => '4',
            '3' => '1',
            '4' => '3',
            '5' => '2',
            '6', '7' => '1',
            default => '1',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyTribMun(): array
    {
        return [
            'cTribNac' => null,
            'tribISSQN' => '4',
            'exigISSQN' => '2',
            'tpRetISSQN' => '1',
            'vBC' => 0.0,
            'pAliq' => 0.0,
            'vISSQN' => 0.0,
            'vISSRet' => 0.0,
        ];
    }

    /**
     * @param  array<string, mixed>  $legacy
     * @return array<string, mixed>
     */
    private function emptyTribFed(array $legacy): array
    {
        $pis = $legacy['pis'] ?? [];
        $cofins = $legacy['cofins'] ?? [];

        return $this->tribFedBlock(
            $pis['cst'] ?? '01',
            0.0,
            (float) ($pis['rate'] ?? 0),
            (float) ($cofins['rate'] ?? 0),
            0.0,
            0.0,
            0.0,
            0.0,
            0.0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function regTrib(?Branch $branch): array
    {
        $crt = (int) ($branch?->crt ?? 3);

        return [
            'opSimpNac' => match ($crt) {
                1, 2 => '3',
                4 => '2',
                default => '1',
            },
            'regEspTrib' => '0',
        ];
    }

    /**
     * @param  array<string, mixed>  $legacy
     * @return array<string, mixed>
     */
    private function totTrib(array $legacy, ?Branch $branch, float $vServ): array
    {
        $pFed = (float) (($branch?->settings ?? [])['p_tot_trib_fed'] ?? 13.45);
        $pEst = (float) (($branch?->settings ?? [])['p_tot_trib_est'] ?? 0);
        $pMun = (float) (($branch?->settings ?? [])['p_tot_trib_mun'] ?? (float) ($legacy['iss']['rate'] ?? 0));
        $pTotal = $pFed + $pEst + $pMun;
        $vTot = FiscalRounding::money($vServ * $pTotal / 100);

        return [
            'pTotTribFed' => $pFed,
            'pTotTribEst' => $pEst,
            'pTotTribMun' => $pMun,
            'pTotTrib' => FiscalRounding::aliq($pTotal),
            'vTotTrib' => $vTot,
            'vTotTribFed' => FiscalRounding::money($vServ * $pFed / 100),
            'vTotTribEst' => FiscalRounding::money($vServ * $pEst / 100),
            'vTotTribMun' => FiscalRounding::money($vServ * $pMun / 100),
        ];
    }
}
