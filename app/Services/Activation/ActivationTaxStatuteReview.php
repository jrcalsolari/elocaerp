<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\FiscalClassTrib;
use App\Models\FiscalCstIbsCbs;
use App\Models\FiscalRateCalendar;
use App\Support\Fiscal\TaxSituationCatalog;

/**
 * Revisa o perfil lido no XML contra as tabelas oficiais do sistema.
 * Não inventa alíquota de ICMS por NCM. Corrige o que a tabela já define:
 * CSOSN no Simples, CST inexistente, CST de PIS/COFINS sem alíquota e IBS/CBS do calendário.
 */
final class ActivationTaxStatuteReview
{
    /**
     * CST de regime normal → CSOSN quando o CRT do XML é Simples ou MEI (Ajuste SINIEF).
     *
     * @var array<string, string>
     */
    private const SIMPLES_CSOSN = [
        '00' => '102',
        '20' => '102',
        '40' => '400',
        '41' => '400',
        '50' => '400',
        '51' => '400',
        '60' => '500',
        '10' => '202',
        '30' => '202',
        '70' => '202',
    ];

    /** CST de PIS/COFINS cuja tabela oficial não admite alíquota. */
    private const PIS_ZERO_CSTS = ['04', '06', '07', '08', '09'];

    /** @var array<string, true>|null */
    private ?array $icmsCodes = null;

    /** @var array<string, true>|null */
    private ?array $ipiCodes = null;

    /** @var array<string, true>|null */
    private ?array $pisCodes = null;

    /** @var array<string, true>|null */
    private ?array $taxedIbsCsts = null;

    /** @var array<string, array{ibs_reduction: float, cbs_reduction: float}>|null */
    private ?array $ibsPairs = null;

    /** @var array<int, array{cbs: float, ibs_state: float, ibs_municipal: float}|null> */
    private array $calendars = [];

    private bool $catalogsReady = false;

    /**
     * @param  array<string, mixed>|null  $hint
     * @param  array{crt?: string, year?: int}  $context
     * @return array<string, mixed>|null
     */
    /**
     * @param  array{
     *     icms?: list<string>,
     *     ipi?: list<string>,
     *     pis?: list<string>,
     *     taxed_ibs?: list<string>,
     *     pairs?: array<string, array{ibs_reduction?: float, cbs_reduction?: float}>,
     *     calendars?: array<int, array{cbs: float, ibs_state: float, ibs_municipal: float}>
     * }  $catalogs
     */
    public function withCatalogs(array $catalogs): self
    {
        $this->icmsCodes = $this->flagList($catalogs['icms'] ?? ['00', '60', '102', '202', '400', '500']);
        $this->ipiCodes = $this->flagList($catalogs['ipi'] ?? ['99', '50']);
        $this->pisCodes = $this->flagList($catalogs['pis'] ?? ['01', '06', '07', '08', '09', '49']);
        $this->taxedIbsCsts = $this->flagList($catalogs['taxed_ibs'] ?? ['000']);
        $this->ibsPairs = [];

        foreach ($catalogs['pairs'] ?? ['000|000001' => []] as $pair => $reduction) {
            $this->ibsPairs[(string) $pair] = [
                'ibs_reduction' => (float) ($reduction['ibs_reduction'] ?? 0),
                'cbs_reduction' => (float) ($reduction['cbs_reduction'] ?? 0),
            ];
        }

        foreach ($catalogs['calendars'] ?? [] as $year => $calendar) {
            $this->calendars[(int) $year] = $calendar;
        }

        $this->catalogsReady = true;

        return $this;
    }

    public function apply(?array $hint, array $context = []): ?array
    {
        if ($hint === null) {
            return null;
        }

        $this->prime();

        $notes = [];
        $crt = (string) ($context['crt'] ?? '');
        $year = (int) ($context['year'] ?? 0);
        $simples = in_array($crt, ['1', '4'], true);

        if (isset($hint['icms']) && is_array($hint['icms'])) {
            $revisedIcms = $this->reviseIcms($hint['icms'], $simples, $notes);

            if (($revisedIcms['cst'] ?? '') === '') {
                unset($hint['icms']);
            } else {
                $hint['icms'] = $revisedIcms;
            }
        }

        foreach (['ipi' => $this->ipiCodes ?? [], 'pis' => $this->pisCodes ?? [], 'cofins' => $this->pisCodes ?? []] as $block => $codes) {
            if (! isset($hint[$block]) || ! is_array($hint[$block])) {
                continue;
            }

            $revised = $this->reviseSimpleTax($block, $hint[$block], $codes, $notes);

            if ($revised === null) {
                unset($hint[$block]);
            } else {
                $hint[$block] = $revised;
            }
        }

        if (isset($hint['ibs_cbs']) && is_array($hint['ibs_cbs'])) {
            $revised = $this->reviseIbs($hint['ibs_cbs'], $year, $notes);

            if ($revised === null) {
                unset($hint['ibs_cbs']);
            } else {
                $hint['ibs_cbs'] = $revised;
            }
        }

        if ($notes !== []) {
            $hint['review_notes'] = array_values(array_unique($notes));
        }

        return $hint;
    }

    /**
     * @param  array<string, mixed>  $icms
     * @param  list<string>  $notes
     * @return array<string, mixed>
     */
    private function reviseIcms(array $icms, bool $simples, array &$notes): array
    {
        $cst = (string) ($icms['cst'] ?? '');

        if ($cst === '') {
            return $icms;
        }

        if ($simples && isset(self::SIMPLES_CSOSN[$cst])) {
            $csosn = self::SIMPLES_CSOSN[$cst];
            $notes[] = "CRT do XML é Simples/MEI e o ICMS veio com CST {$cst}. No Simples o código é o CSOSN {$csosn}.";
            $icms['cst'] = $csosn;

            if (in_array($csosn, ['400', '500'], true)) {
                $icms['rate_percent'] = 0.0;
            }

            return $icms;
        }

        if (! isset($this->icmsCodes[$cst])) {
            $notes[] = "CST/CSOSN de ICMS {$cst} não existe na tabela oficial. O grupo não herda esse código.";

            return [];
        }

        return $icms;
    }

    /**
     * @param  array<string, mixed>  $rule
     * @param  array<string, true>  $codes
     * @param  list<string>  $notes
     * @return array<string, mixed>|null
     */
    private function reviseSimpleTax(string $block, array $rule, array $codes, array &$notes): ?array
    {
        $cst = (string) ($rule['cst'] ?? '');
        $label = strtoupper($block);

        if ($cst === '' || ! isset($codes[$cst])) {
            $notes[] = "CST de {$label} {$cst} não existe na tabela oficial. O grupo não herda esse código.";

            return null;
        }

        $rate = isset($rule['rate_percent']) ? (float) $rule['rate_percent'] : 0.0;

        if (in_array($cst, self::PIS_ZERO_CSTS, true) && $rate > 0) {
            $notes[] = "CST {$cst} de {$label} é alíquota zero, isenção ou não incidência. A alíquota {$rate}% do XML foi zerada.";
            $rule['rate_percent'] = 0.0;
        }

        if (in_array($block, ['pis', 'cofins'], true) && $cst === '01' && $rate <= 0) {
            $notes[] = "CST 01 de {$label} é operação tributável com alíquota básica, mas o XML veio sem percentual. A alíquota não foi inventada.";
        }

        return $rule;
    }

    /**
     * @param  array<string, mixed>  $ibs
     * @param  list<string>  $notes
     * @return array<string, mixed>|null
     */
    private function reviseIbs(array $ibs, int $year, array &$notes): ?array
    {
        $cst = (string) ($ibs['cst_code'] ?? $ibs['tax_classification'] ?? '');
        $classTrib = (string) ($ibs['class_trib_code'] ?? '');
        $pair = $cst.'|'.$classTrib;

        if ($cst === '' || $classTrib === '' || ! isset($this->ibsPairs[$pair])) {
            $notes[] = "Par IBS/CBS {$cst} + {$classTrib} não existe no catálogo oficial. O grupo não herda essa classificação.";

            return null;
        }

        $calendar = $this->calendar($year);

        if ($calendar === null) {
            return $ibs;
        }

        $reduction = $this->ibsPairs[$pair];
        $taxed = isset($this->taxedIbsCsts[$cst]);
        $expected = [
            'cbs_rate' => $taxed ? $this->reduced($calendar['cbs'], $reduction['cbs_reduction']) : 0.0,
            'ibs_state_rate' => $taxed ? $this->reduced($calendar['ibs_state'], $reduction['ibs_reduction']) : 0.0,
            'ibs_municipal_rate' => $taxed ? $this->reduced($calendar['ibs_municipal'], $reduction['ibs_reduction']) : 0.0,
        ];
        $changed = false;

        foreach ($expected as $field => $rate) {
            $current = isset($ibs[$field]) ? (float) $ibs[$field] : 0.0;

            if (abs($current - $rate) > 0.02) {
                $ibs[$field] = $rate;
                $changed = true;
            }
        }

        if ($changed) {
            $notes[] = "Alíquotas de IBS/CBS do XML não batem com o calendário de {$year} para o CST {$cst}. O grupo usa o calendário oficial.";
        }

        return $ibs;
    }

    private function prime(): void
    {
        if ($this->catalogsReady || $this->icmsCodes !== null) {
            return;
        }

        $catalog = TaxSituationCatalog::forForm();
        $this->icmsCodes = $this->codeSet($catalog['icms'] ?? []);
        $this->ipiCodes = $this->codeSet($catalog['ipi'] ?? []);
        $this->pisCodes = $this->codeSet($catalog['pis'] ?? []);
        $this->taxedIbsCsts = [];
        $this->ibsPairs = [];

        foreach (FiscalCstIbsCbs::query()->where('active', true)->get(['code', 'exige_tributacao']) as $cst) {
            if ($cst->exige_tributacao) {
                $this->taxedIbsCsts[(string) $cst->code] = true;
            }
        }

        foreach (FiscalClassTrib::query()->where('active', true)->get(['code', 'cst_code', 'ibs_reduction_percent', 'cbs_reduction_percent']) as $row) {
            $this->ibsPairs[$row->cst_code.'|'.$row->code] = [
                'ibs_reduction' => (float) ($row->ibs_reduction_percent ?? 0),
                'cbs_reduction' => (float) ($row->cbs_reduction_percent ?? 0),
            ];
        }
    }

    /**
     * @return array{cbs: float, ibs_state: float, ibs_municipal: float}|null
     */
    private function calendar(int $year): ?array
    {
        if ($year < 2000) {
            return null;
        }

        if (array_key_exists($year, $this->calendars)) {
            return $this->calendars[$year];
        }

        $row = FiscalRateCalendar::query()->where('year', $year)->first();

        if ($row === null) {
            return $this->calendars[$year] = null;
        }

        return $this->calendars[$year] = [
            'cbs' => (float) $row->cbs_rate,
            'ibs_state' => (float) $row->ibs_state_rate,
            'ibs_municipal' => (float) $row->ibs_municipal_rate,
        ];
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, true>
     */
    private function flagList(array $codes): array
    {
        $set = [];

        foreach ($codes as $code) {
            $set[(string) $code] = true;
        }

        return $set;
    }

    /**
     * @param  list<array{code: string}>  $rows
     * @return array<string, true>
     */
    private function codeSet(array $rows): array
    {
        $set = [];

        foreach ($rows as $row) {
            $set[(string) $row['code']] = true;
        }

        return $set;
    }

    private function reduced(float $rate, float $reductionPercent): float
    {
        if ($reductionPercent <= 0) {
            return round($rate, 4);
        }

        return round($rate * (1 - ($reductionPercent / 100)), 4);
    }
}
