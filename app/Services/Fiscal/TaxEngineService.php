<?php

namespace App\Services\Fiscal;

use App\Enums\LineType;
use App\Enums\TaxRegime;
use App\Models\Branch;
use App\Models\CommercialDocument;
use App\Models\FiscalClassTrib;
use App\Models\FiscalIndOp;
use App\Models\FiscalRateCalendar;
use App\Models\OperationNature;
use App\Models\Partner;
use App\Models\TaxGroup;
use App\Models\TaxRegimeSetting;
use App\Support\Fiscal\FiscalRates;
use App\Support\Fiscal\FiscalRounding;
use App\Support\Fiscal\IcmsRuleResolver;

/**
 * Motor fiscal unificado — blocos legacy + reforma (RN-FAT-07 a RN-FAT-45).
 *
 * Nunca soma ICMS+PIS+CBS na mesma base. Ordem UB16-10 para vBC IBS/CBS.
 */
class TaxEngineService
{
    public function __construct(
        private readonly LineClassifier $lineClassifier,
        private readonly WithholdingEngine $withholdingEngine,
        private readonly IcmsGoodsCalculator $icmsGoodsCalculator,
        private readonly NfsePayloadBuilder $nfsePayloadBuilder,
        private readonly Lc227InstituteOrder $lc227InstituteOrder,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function calculate(array $input): array
    {
        $classified = $this->lineClassifier->classify($input);
        $lines = $classified['lines'];
        $baseAmount = $classified['taxable_amount'];
        $freightAmount = $classified['freight_amount'];
        $competenceDate = $input['competence_date'] ?? now()->toDateString();
        $year = (int) date('Y', strtotime((string) $competenceDate));
        $document = $input['commercial_document'] ?? null;
        $document = $document instanceof CommercialDocument ? $document : null;

        $partner = $this->resolvePartner($input);
        $branch = $this->resolveBranch($input);
        $taxGroup = $this->resolveTaxGroup($input);
        $operationNature = $this->resolveOperationNature($input);
        $stateCode = strtoupper((string) ($input['destination_state'] ?? $partner?->addresses()->where('is_primary', true)->value('state') ?? 'SP'));
        $isShipment = (bool) ($input['is_shipment'] ?? false);
        $isReturn = (bool) ($input['is_return'] ?? false);
        $operationType = (string) ($input['operation_type'] ?? $document?->metadata['operation_type'] ?? 'rental');
        if (! array_key_exists('is_shipment', $input)) {
            $isShipment = in_array($operationType, ['comodato', 'demo', 'transfer'], true);
        }
        if (! array_key_exists('is_return', $input) && $operationType === 'return') {
            $isReturn = true;
        }
        $isSameCompanyTransfer = (bool) ($input['is_same_company_transfer'] ?? $operationType === 'transfer');
        $indFinal = (bool) ($input['ind_final'] ?? $partner?->ind_final ?? false);
        $indIeDest = (int) ($input['ind_ie_dest'] ?? $partner?->ind_ie_dest ?? 9);
        $laborAssignment = (bool) ($input['labor_assignment'] ?? false);
        $presencialDispensa = (bool) ($input['presencial_dispensa_licitacao'] ?? false);

        $rateCalendar = FiscalRateCalendar::query()->where('year', $year)->first()
            ?? FiscalRateCalendar::query()->orderByDesc('year')->first();

        $operationNatureId = $operationNature?->id
            ?? (isset($input['operation_nature_id']) ? (string) $input['operation_nature_id'] : null);

        $legacy = $this->calculateLegacy(
            $baseAmount,
            $freightAmount,
            $taxGroup,
            $operationNature,
            $stateCode,
            $isShipment,
            $isReturn,
            $lines,
            $laborAssignment,
            $branch,
            $indFinal,
            $indIeDest,
            $operationNatureId,
        );

        $dfeType = $this->resolveDfeType($isShipment, $isReturn, $lines, $input);

        $reform = $this->calculateReform(
            $baseAmount,
            $freightAmount,
            $legacy,
            $taxGroup,
            $rateCalendar,
            $partner,
            $branch,
            $presencialDispensa,
            $year,
            $isShipment,
            $isReturn,
            $isSameCompanyTransfer,
            $lines,
            $dfeType,
            $input,
            $operationNatureId,
        );

        $withholdings = $this->withholdingEngine->calculate($lines, $partner, $branch, $laborAssignment);

        $inssAmount = round(
            collect($withholdings['lines'] ?? [])
                ->filter(fn (array $line) => ($line['revenue_code'] ?? '') === 'INSS')
                ->sum('amount'),
            FiscalRates::MONEY_DECIMALS,
        );
        $legacy['inss']['amount'] = $inssAmount;
        if ($inssAmount > 0) {
            $legacy['total'] = round(($legacy['total'] ?? 0) + $inssAmount, FiscalRates::MONEY_DECIMALS);
        }

        $indDest = $this->resolveIndDest($input, $branch, $document ?? null);

        $grossAmount = $baseAmount + $freightAmount;
        $withholdingTotal = round(collect($withholdings['lines'] ?? [])->sum('amount'), FiscalRates::MONEY_DECIMALS);
        $netAmount = round($grossAmount - $withholdingTotal, FiscalRates::MONEY_DECIMALS);
        $reformForTax = ($reform['skip_das'] ?? false) ? 0.0 : ($reform['total'] ?? 0);
        $cTribNac = $this->resolvePrimaryCTribNac($lines, $isShipment);

        $nfse = $this->nfsePayloadBuilder->build(
            $lines,
            $legacy,
            $withholdings,
            $branch,
            $partner,
            $grossAmount,
            $classified['unconditional_discount'],
            $cTribNac,
        );

        return [
            'base_amount' => $baseAmount,
            'freight_amount' => $freightAmount,
            'deposit_amount' => $classified['deposit_amount'],
            'unconditional_discount' => $classified['unconditional_discount'],
            'gross_amount' => $grossAmount,
            'net_amount' => $netAmount,
            'destination_state' => $stateCode,
            'competence_date' => $competenceDate,
            'classified_lines' => $lines,
            'tax_group' => $taxGroup?->only(['id', 'name']),
            'operation_nature' => $operationNature?->only(['id', 'name', 'pattern']),
            'partner_context' => $this->partnerContext($partner),
            'legacy' => $legacy,
            'reform' => $reform,
            'withholdings' => $withholdings,
            'withholding_amount' => $withholdingTotal,
            'tax_amount' => round(($legacy['total'] ?? 0) + $reformForTax, FiscalRates::MONEY_DECIMALS),
            'fato_gerador' => $this->resolveFatoGerador($partner),
            'cfop' => $this->resolveCfop($operationNature, $stateCode, $branch, $isShipment, $isReturn, $lines),
            'c_trib_nac' => $cTribNac,
            'nfse' => $nfse,
            'dfe_type' => $dfeType,
            'ind_dest' => $indDest,
            'simples_annex' => $this->simplesAnnex($branch),
            'informative_note' => 'Valores IBS/CBS conforme cronograma LC 214/2025 e calendário '.$year.'.',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function simulate(array $input): array
    {
        return $this->calculate($input);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function calculateLegacy(
        float $baseAmount,
        float $freightAmount,
        ?TaxGroup $taxGroup,
        ?OperationNature $operationNature,
        string $stateCode,
        bool $isShipment,
        bool $isReturn,
        array $lines,
        bool $laborAssignment,
        ?Branch $branch,
        bool $indFinal,
        ?int $indIeDest = null,
        ?string $operationNatureId = null,
    ): array {
        $hasRental = $this->hasType($lines, LineType::RentalMovable) || $this->hasType($lines, LineType::RentalRealty)
            || ($operationNature?->pattern ?? '') === 'rental';
        $hasGoods = $this->hasType($lines, LineType::Goods);
        $emitterSimples = $this->isSimples($branch);
        $branchId = $branch?->id;

        $icmsRule = IcmsRuleResolver::resolve($taxGroup, $stateCode, $branchId, $operationNatureId);

        $icmsCst = $isShipment
            ? ($emitterSimples ? FiscalRates::ICMS_CSOSN_NOT_TAXED : FiscalRates::ICMS_CST_NOT_TAXED)
            : ($icmsRule?->cst ?? '00');
        $icmsRate = ($isShipment || $hasRental) && ! $hasGoods ? 0.0 : (float) ($icmsRule?->rate_percent ?? 0);

        if ($hasRental && ! $isShipment && ! $hasGoods) {
            $icmsRate = 0.0;
            $icmsCst = $emitterSimples ? FiscalRates::ICMS_CSOSN_NOT_TAXED : FiscalRates::ICMS_CST_NOT_TAXED;
        }

        $icmsBase = $baseAmount + $freightAmount;
        $icmsAmount = $icmsRate > 0
            ? round($icmsBase / (1 - $icmsRate / 100) - $icmsBase, FiscalRates::MONEY_DECIMALS)
            : 0.0;

        $goodsIcms = null;
        if ($hasGoods && ! $isShipment) {
            $goodsAmount = $this->sumType($lines, LineType::Goods);
            $originState = strtoupper((string) ($branch?->address['state'] ?? 'SP'));
            $goodsLine = collect($lines)->first(
                fn (array $line) => LineType::fromAlias((string) ($line['type'] ?? '')) === LineType::Goods,
            );
            $goodsIcms = $this->icmsGoodsCalculator->calculate(
                $goodsAmount,
                $taxGroup,
                $stateCode,
                $originState,
                $indFinal,
                $indIeDest,
                $goodsLine['ncm'] ?? null,
                $goodsLine['cest'] ?? null,
                isset($goodsLine['origin']) ? (string) $goodsLine['origin'] : null,
                $branchId,
                $operationNatureId,
            );
            $icmsAmount = $goodsIcms['amount'];
            $icmsRate = $goodsIcms['rate'];
            $icmsCst = $goodsIcms['cst'];
            $icmsBase = $goodsIcms['base'];
        }

        $ipiRule = $taxGroup?->resolveIpiRule($branchId, $operationNatureId);
        $ipiRate = $hasGoods ? (float) ($ipiRule?->rate_percent ?? 0) : 0.0;
        $goodsAmount = $this->sumType($lines, LineType::Goods);
        if ($hasGoods && ($ipiRule?->calculation_type ?? '') === 'quantidade' && $ipiRule?->rate_amount) {
            $ipiAmount = round($goodsAmount * (float) $ipiRule->rate_amount, FiscalRates::MONEY_DECIMALS);
        } else {
            $ipiAmount = round($goodsAmount * $ipiRate / 100, FiscalRates::MONEY_DECIMALS);
        }

        $pisCofins = $this->pisCofinsRates($lines, $branch, $taxGroup, $isShipment, $operationNatureId);
        $pisCofinsBase = max(0, $baseAmount - $icmsAmount);
        $pisRule = $taxGroup?->resolvePisRule($branchId, $operationNatureId);
        if (($pisRule?->calculation_type ?? '') === 'quantidade' && $pisRule?->rate_amount) {
            $pisAmount = round($pisCofinsBase * (float) $pisRule->rate_amount, FiscalRates::MONEY_DECIMALS);
        } else {
            $pisAmount = round($pisCofinsBase * $pisCofins['pis'] / 100, FiscalRates::MONEY_DECIMALS);
        }
        $cofinsRule = $taxGroup?->resolveCofinsRule($branchId, $operationNatureId);
        if (($cofinsRule?->calculation_type ?? '') === 'quantidade' && $cofinsRule?->rate_amount) {
            $cofinsAmount = round($pisCofinsBase * (float) $cofinsRule->rate_amount, FiscalRates::MONEY_DECIMALS);
        } else {
            $cofinsAmount = round($pisCofinsBase * $pisCofins['cofins'] / 100, FiscalRates::MONEY_DECIMALS);
        }

        $issAmount = 0.0;
        $issRate = 0.0;
        $issExigibility = '1';
        foreach ($lines as $line) {
            $type = LineType::fromAlias((string) ($line['type'] ?? ''));
            if ($type === LineType::Service) {
                $issRate = (float) ($line['iss_rate'] ?? 5.0);
                $issAmount += round(((float) ($line['amount'] ?? 0)) * $issRate / 100, FiscalRates::MONEY_DECIMALS);
                $issExigibility = (string) ($line['iss_exigibility'] ?? '1');
            }
        }
        if ($hasRental && ! $this->hasType($lines, LineType::Service)) {
            $issExigibility = '2';
        }

        $goodsExtras = 0.0;
        if ($goodsIcms) {
            $goodsExtras += (float) ($goodsIcms['fcp']['amount'] ?? 0);
            $goodsExtras += (float) ($goodsIcms['st']['amount'] ?? 0);
            $goodsExtras += (float) ($goodsIcms['st']['fcp_st'] ?? 0);
            $goodsExtras += (float) ($goodsIcms['difal']['amount'] ?? 0);
        }

        $legacyTotal = $icmsAmount + $ipiAmount + $pisAmount + $cofinsAmount + $issAmount + $goodsExtras;

        return [
            'icms' => [
                'rate' => $icmsRate,
                'amount' => $icmsAmount,
                'cst' => $icmsCst,
                'base' => $icmsBase,
                'goods' => $goodsIcms,
            ],
            'ipi' => ['rate' => $ipiRate, 'amount' => $ipiAmount, 'cst' => $ipiRule?->cst],
            'pis' => [
                'rate' => $pisCofins['pis'],
                'amount' => $pisAmount,
                'cst' => $pisCofins['cst'],
                'cumulative' => $pisCofins['cumulative'],
            ],
            'cofins' => [
                'rate' => $pisCofins['cofins'],
                'amount' => $cofinsAmount,
                'cst' => $pisCofins['cst'],
                'cumulative' => $pisCofins['cumulative'],
            ],
            'iss' => [
                'rate' => $issRate,
                'amount' => $issAmount,
                'exigibility' => $issExigibility,
            ],
            'inss' => ['rate' => $laborAssignment ? FiscalRates::INSS_LABOR_ASSIGNMENT : 0.0, 'amount' => 0.0],
            'total' => round($legacyTotal, FiscalRates::MONEY_DECIMALS),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array{pis: float, cofins: float, cumulative: bool, cst: string}
     */
    private function pisCofinsRates(array $lines, ?Branch $branch, ?TaxGroup $taxGroup, bool $isShipment, ?string $operationNatureId = null): array
    {
        if ($isShipment) {
            return ['pis' => 0.0, 'cofins' => 0.0, 'cumulative' => true, 'cst' => '08'];
        }

        if ($this->isSimples($branch)) {
            return ['pis' => 0.0, 'cofins' => 0.0, 'cumulative' => true, 'cst' => '49'];
        }

        $hasOwnRental = collect($lines)->contains(
            fn (array $line) => LineType::fromAlias((string) ($line['type'] ?? '')) === LineType::RentalMovable
                && ($line['own_asset'] ?? true)
        );

        if ($hasOwnRental) {
            // Não cumulativo só existe no Lucro Real (Leis 10.637/02 e 10.833/03); nos demais regimes a escolha da filial não se aplica.
            $pisMode = TaxRegime::fromBranch($branch?->tax_regime)->isNonCumulative()
                ? (string) ($branch?->rental_pis_mode ?? 'non_cumulative')
                : 'cumulative';
            if ($pisMode === 'cumulative') {
                return [
                    'pis' => FiscalRates::PIS_CUMULATIVE,
                    'cofins' => FiscalRates::COFINS_CUMULATIVE,
                    'cumulative' => true,
                    'cst' => '01',
                ];
            }

            return [
                'pis' => FiscalRates::PIS_NON_CUMULATIVE,
                'cofins' => FiscalRates::COFINS_NON_CUMULATIVE,
                'cumulative' => false,
                'cst' => '01',
            ];
        }

        $branchId = $branch?->id;
        $pisRule = $taxGroup?->resolvePisRule($branchId, $operationNatureId);
        $cofinsRule = $taxGroup?->resolveCofinsRule($branchId, $operationNatureId);

        $regime = TaxRegime::fromBranch($branch?->tax_regime);
        if ($regime->isNonCumulative()) {
            return [
                'pis' => (float) ($pisRule?->rate_percent ?? FiscalRates::PIS_NON_CUMULATIVE),
                'cofins' => (float) ($cofinsRule?->rate_percent ?? FiscalRates::COFINS_NON_CUMULATIVE),
                'cumulative' => false,
                'cst' => $pisRule?->cst ?? '01',
            ];
        }

        return [
            'pis' => (float) ($pisRule?->rate_percent ?? FiscalRates::PIS_CUMULATIVE),
            'cofins' => (float) ($cofinsRule?->rate_percent ?? FiscalRates::COFINS_CUMULATIVE),
            'cumulative' => true,
            'cst' => $pisRule?->cst ?? '01',
        ];
    }

    /**
     * @param  array<string, mixed>  $legacy
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function calculateReform(
        float $baseAmount,
        float $freightAmount,
        array $legacy,
        ?TaxGroup $taxGroup,
        ?FiscalRateCalendar $rateCalendar,
        ?Partner $partner,
        ?Branch $branch,
        bool $presencialDispensa,
        int $year,
        bool $isShipment,
        bool $isReturn,
        bool $isSameCompanyTransfer,
        array $lines,
        string $dfeType,
        array $input,
        ?string $operationNatureId = null,
    ): array {
        $ibsCbsRule = $taxGroup?->resolveIbsCbsRule($branch?->id, $operationNatureId);
        $hasRealty = $this->hasType($lines, LineType::RentalRealty);
        if ($isShipment) {
            $cstCode = FiscalRates::CST_IBS_TRANSFER;
            $classTribCode = $isSameCompanyTransfer
                ? FiscalRates::CLASS_TRIB_TRANSFER
                : FiscalRates::CLASS_TRIB_NON_INCIDENCE;
        } elseif ($hasRealty) {
            $cstCode = $ibsCbsRule?->cst_code && $ibsCbsRule->cst_code !== FiscalRates::CST_IBS_INTEGRAL
                ? $ibsCbsRule->cst_code
                : '200';
            $classTribCode = $ibsCbsRule?->class_trib_code && $ibsCbsRule->class_trib_code !== FiscalRates::CLASS_TRIB_INTEGRAL
                ? $ibsCbsRule->class_trib_code
                : FiscalRates::CLASS_TRIB_REALTY_70;
        } else {
            $cstCode = $ibsCbsRule?->cst_code ?? FiscalRates::CST_IBS_INTEGRAL;
            $classTribCode = $ibsCbsRule?->class_trib_code ?? FiscalRates::CLASS_TRIB_INTEGRAL;
        }

        $classTrib = FiscalClassTrib::query()
            ->where('code', $classTribCode)
            ->where('cst_code', $cstCode)
            ->first();

        // RN-FAT-11: alíquota do calendário oficial, grupo só como override excepcional.
        $cbsRate = (float) ($rateCalendar?->cbs_rate ?? $ibsCbsRule?->cbs_rate ?? 0.9);
        $ibsStateRate = (float) ($rateCalendar?->ibs_state_rate ?? $ibsCbsRule?->ibs_state_rate ?? 0.1);
        $ibsMunicipalRate = (float) ($rateCalendar?->ibs_municipal_rate ?? $ibsCbsRule?->ibs_municipal_rate ?? 0);

        if ($ibsCbsRule?->cbs_rate && $rateCalendar && (float) $ibsCbsRule->cbs_rate !== (float) $rateCalendar->cbs_rate) {
            $cbsRate = (float) $ibsCbsRule->cbs_rate;
        }

        if ($classTrib) {
            if ($classTrib->cbs_reduction_percent) {
                $cbsRate *= (1 - (float) $classTrib->cbs_reduction_percent / 100);
            }
            if ($classTrib->ibs_reduction_percent) {
                $ibsStateRate *= (1 - (float) $classTrib->ibs_reduction_percent / 100);
                $ibsMunicipalRate *= (1 - (float) $classTrib->ibs_reduction_percent / 100);
            }
        }

        $icmsDeduction = $dfeType === 'nfse' ? 0.0 : (float) ($legacy['icms']['amount'] ?? 0);
        $goods = $legacy['icms']['goods'] ?? [];
        // NT 2025.002 UB16-10 / LC 214/2025: a base do IBS/CBS exclui os tributos anteriores.
        $priorTaxes = 0.0;
        if ($dfeType !== 'nfse') {
            $priorTaxes = (float) ($goods['fcp']['amount'] ?? 0)
                + (float) ($goods['difal']['vICMSUFDest'] ?? 0)
                + (float) ($goods['difal']['vFCPUFDest'] ?? 0);
        }

        $vBcIbsCbs = max(0, round(
            $baseAmount + $freightAmount
            - ($legacy['pis']['amount'] ?? 0)
            - ($legacy['cofins']['amount'] ?? 0)
            - $icmsDeduction
            - $priorTaxes
            - ($legacy['iss']['amount'] ?? 0),
            FiscalRates::MONEY_DECIMALS,
        ));

        $govContext = $this->withholdingEngine->isPublicPurchaser($partner);
        $emitterSimples = $this->isSimples($branch);
        $applyGovReducer = $govContext && ! $presencialDispensa && ! $emitterSimples && $year >= 2027;

        $govReducerPercent = $applyGovReducer
            ? (float) ($rateCalendar?->gov_reducer_percent ?? 50)
            : 0.0;

        $effectiveFactor = (1 - $govReducerPercent / 100);

        $setting = $this->regimeSetting($branch, $year);
        if ($setting) {
            $effectiveFactor *= ((float) $setting->reform_percent) / 100;
        }

        $instituteOrder = $this->lc227InstituteOrder->apply([
            'g_red' => null,
            'g_compra_gov' => null,
            'gov_reducer_percent' => $govReducerPercent,
        ], $effectiveFactor);
        $effectiveFactor = $instituteOrder['factor'];

        $cbsEffectiveRate = round($cbsRate * $effectiveFactor, FiscalRates::ALIQ_DECIMALS);
        $ibsStateEffectiveRate = round($ibsStateRate * $effectiveFactor, FiscalRates::ALIQ_DECIMALS);
        $ibsMunicipalEffectiveRate = round($ibsMunicipalRate * $effectiveFactor, FiscalRates::ALIQ_DECIMALS);

        $gCompraGov = null;
        if ($govContext && ! $presencialDispensa && ! $emitterSimples) {
            $gCompraGov = $this->buildGCompraGov(
                $partner,
                $cbsEffectiveRate,
                $ibsStateEffectiveRate,
                $ibsMunicipalEffectiveRate,
                $vBcIbsCbs,
            );
            if ($gCompraGov) {
                $cbsEffectiveRate = $gCompraGov['cbs_rate'];
                $ibsStateEffectiveRate = $gCompraGov['ibs_state_rate'];
                $ibsMunicipalEffectiveRate = $gCompraGov['ibs_municipal_rate'];
            }
        }

        $cbsAmount = $isShipment ? 0.0 : FiscalRounding::money($vBcIbsCbs * $cbsEffectiveRate / 100);
        $ibsStateAmount = $isShipment ? 0.0 : FiscalRounding::money($vBcIbsCbs * $ibsStateEffectiveRate / 100);
        $ibsMunicipalAmount = $isShipment ? 0.0 : FiscalRounding::money($vBcIbsCbs * $ibsMunicipalEffectiveRate / 100);
        $reformTotal = FiscalRounding::money($cbsAmount + $ibsStateAmount + $ibsMunicipalAmount);

        $lineAmounts = $this->allocateReformByLines(
            $lines,
            $vBcIbsCbs,
            $cbsEffectiveRate,
            $ibsStateEffectiveRate,
            $ibsMunicipalEffectiveRate,
            $isShipment,
            $reformTotal,
        );

        // LC 214/2025 art. 348 III c — https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp214.htm
        $skipDas = $emitterSimples && $year === 2026;

        $indicators = $classTrib?->indicatorMap() ?? [];
        $gTribRegular = null;
        if (($indicators['ind_gTribRegular'] ?? 0) == 1) {
            $gTribRegular = [
                'CSTReg' => $ibsCbsRule?->cst_reg ?? FiscalRates::CST_IBS_INTEGRAL,
                'cClassTribReg' => $ibsCbsRule?->class_trib_reg ?? FiscalRates::CLASS_TRIB_REGULAR,
            ];
        }

        $gRed = null;
        if (($indicators['ind_gRed'] ?? 0) == 1 && $classTrib) {
            $gRed = [
                'pRedIBS' => (float) ($classTrib->ibs_reduction_percent ?? 0),
                'pRedCBS' => (float) ($classTrib->cbs_reduction_percent ?? 0),
            ];
        }

        return [
            'cst' => $cstCode,
            'class_trib' => $classTribCode,
            'v_bc' => $isShipment ? 0.0 : $vBcIbsCbs,
            'c_cred_pres' => $ibsCbsRule?->c_cred_pres,
            'cbs' => ['rate' => $isShipment ? 0.0 : $cbsEffectiveRate, 'amount' => $cbsAmount, 'base' => $isShipment ? 0.0 : $vBcIbsCbs],
            'ibs_state' => ['rate' => $isShipment ? 0.0 : $ibsStateEffectiveRate, 'amount' => $ibsStateAmount],
            'ibs_municipal' => ['rate' => $isShipment ? 0.0 : $ibsMunicipalEffectiveRate, 'amount' => $ibsMunicipalAmount],
            'gov_reducer_percent' => $govReducerPercent,
            'g_compra_gov' => $gCompraGov,
            'g_trib_regular' => $gTribRegular,
            'g_red' => $gRed,
            'indicators' => $indicators,
            'skip_das' => $skipDas,
            'c_ind_op' => $this->resolveCIndOp($govContext, $isShipment, $isReturn, $isSameCompanyTransfer, $lines, $input),
            'line_amounts' => $lineAmounts,
            'institute_order' => $instituteOrder['applied'] ?? [],
            'total' => $reformTotal,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<float>
     */
    private function allocateReformByLines(
        array $lines,
        float $vBc,
        float $cbsRate,
        float $ibsStateRate,
        float $ibsMunicipalRate,
        bool $isShipment,
        float $targetTotal = 0.0,
    ): array {
        if ($isShipment || $vBc <= 0 || $lines === []) {
            return [];
        }

        $totalRate = $cbsRate + $ibsStateRate + $ibsMunicipalRate;
        $lineTotal = max(0.01, array_sum(array_map(fn (array $l) => (float) ($l['amount'] ?? 0), $lines)));
        $amounts = [];
        $allocated = 0.0;

        foreach ($lines as $index => $line) {
            $share = (float) ($line['amount'] ?? 0) / $lineTotal;
            $lineBc = FiscalRounding::money($vBc * $share);
            $lineTax = FiscalRounding::money($lineBc * $totalRate / 100);
            $amounts[$index] = $lineTax;
            $allocated = FiscalRounding::money($allocated + $lineTax);
        }

        $expectedTotal = $targetTotal > 0
            ? $targetTotal
            : FiscalRounding::money($vBc * $totalRate / 100);

        if ($amounts !== [] && abs($allocated - $expectedTotal) > 0.001) {
            $last = array_key_last($amounts);
            $amounts[$last] = FiscalRounding::money(
                ($amounts[$last] ?? 0) + $expectedTotal - $allocated
            );
        }

        return array_values($amounts);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $input
     */
    private function resolveCIndOp(
        bool $govContext,
        bool $isShipment,
        bool $isReturn,
        bool $isSameCompanyTransfer,
        array $lines,
        array $input,
    ): int {
        $operationType = $input['operation_type'] ?? null;
        $pattern = match (true) {
            $govContext => 'gov_purchase',
            $isReturn || $operationType === 'return' => 'return',
            $isSameCompanyTransfer || $operationType === 'transfer' => 'transfer',
            $operationType === 'demo' => 'demo',
            $isShipment || in_array($operationType, ['comodato', 'demo', 'transfer'], true) => 'shipment',
            $this->hasType($lines, LineType::Goods) => 'sale',
            default => 'rental',
        };

        return (int) (FiscalIndOp::query()->where('operation_pattern', $pattern)->value('code') ?? 0);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveIndDest(array $input, ?Branch $branch, ?CommercialDocument $document): int
    {
        $usageIbge = $input['usage_location_ibge']
            ?? $document?->metadata['usage_location_ibge']
            ?? null;
        $branchIbge = $branch?->ibge_code;

        if ($usageIbge && $branchIbge && (string) $usageIbge !== (string) $branchIbge) {
            return 1;
        }

        return (int) ($input['ind_dest'] ?? 0);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildGCompraGov(
        ?Partner $partner,
        float $cbsRate,
        float $ibsStateRate,
        float $ibsMunicipalRate,
        float $base,
    ): ?array {
        $tpEnteGov = $partner?->tp_ente_gov;
        if (! $tpEnteGov) {
            return null;
        }

        $totalRate = $cbsRate + $ibsStateRate + $ibsMunicipalRate;
        $totalAmount = round($base * $totalRate / 100, FiscalRates::MONEY_DECIMALS);

        return match ((int) $tpEnteGov) {
            1 => [
                'tp_ente_gov' => 1,
                'tp_oper_gov' => 1,
                'cbs_rate' => $totalRate,
                'ibs_state_rate' => 0.0,
                'ibs_municipal_rate' => 0.0,
                'cbs_amount' => $totalAmount,
                'ibs_state_amount' => 0.0,
                'ibs_municipal_amount' => 0.0,
            ],
            2, 3 => [
                'tp_ente_gov' => (int) $tpEnteGov,
                'tp_oper_gov' => 1,
                'cbs_rate' => 0.0,
                'ibs_state_rate' => $totalRate,
                'ibs_municipal_rate' => 0.0,
                'cbs_amount' => 0.0,
                'ibs_state_amount' => $totalAmount,
                'ibs_municipal_amount' => 0.0,
            ],
            4 => [
                'tp_ente_gov' => 4,
                'tp_oper_gov' => 1,
                'cbs_rate' => 0.0,
                'ibs_state_rate' => 0.0,
                'ibs_municipal_rate' => $totalRate,
                'cbs_amount' => 0.0,
                'ibs_state_amount' => 0.0,
                'ibs_municipal_amount' => $totalAmount,
            ],
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function partnerContext(?Partner $partner): array
    {
        if (! $partner) {
            return [];
        }

        return [
            'id' => $partner->id,
            'public_sphere' => $partner->public_sphere,
            'tp_ente_gov' => $partner->tp_ente_gov,
            'is_public_law' => $partner->is_public_law,
            'is_public_company' => $partner->is_public_company,
            'ind_ie_dest' => $partner->ind_ie_dest,
        ];
    }

    private function resolveFatoGerador(?Partner $partner): string
    {
        if ($this->withholdingEngine->isPublicPurchaser($partner) && ($partner?->is_public_law ?? false)) {
            return 'pagamento'; // LC 214/2025 art. 10 § 2º
        }

        return 'competencia'; // LC 214/2025 art. 10 § 3º
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function resolveCfop(?OperationNature $nature, string $destState, ?Branch $branch, bool $isShipment, bool $isReturn, array $lines): ?string
    {
        $branchState = strtoupper((string) ($branch?->address['state'] ?? 'SP'));
        $internal = $destState === $branchState;

        if ($isReturn) {
            return $internal ? FiscalRates::CFOP_RETURN_INTERNAL : FiscalRates::CFOP_RETURN_INTERSTATE;
        }

        if ($isShipment) {
            return $internal ? FiscalRates::CFOP_SHIPMENT_INTERNAL : FiscalRates::CFOP_SHIPMENT_INTERSTATE;
        }

        if ($this->hasType($lines, LineType::Goods)) {
            return $internal ? FiscalRates::CFOP_SALE_INTERNAL : FiscalRates::CFOP_SALE_INTERSTATE;
        }

        if (! $nature) {
            return null;
        }

        return $internal ? $nature->cfop_internal : $nature->cfop_interstate;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function resolvePrimaryCTribNac(array $lines, bool $isShipment): ?string
    {
        if ($isShipment) {
            return null;
        }

        foreach ($lines as $line) {
            if (! empty($line['c_trib_nac'])) {
                return $line['c_trib_nac'];
            }
        }

        return FiscalRates::CTRIB_NAC_RENTAL_MOVABLE;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function hasType(array $lines, LineType $type): bool
    {
        foreach ($lines as $line) {
            if (LineType::fromAlias((string) ($line['type'] ?? '')) === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function sumType(array $lines, LineType $type): float
    {
        $sum = 0.0;
        foreach ($lines as $line) {
            if (LineType::fromAlias((string) ($line['type'] ?? '')) === $type) {
                $sum += (float) ($line['amount'] ?? 0);
            }
        }

        return $sum;
    }

    private function isSimples(?Branch $branch): bool
    {
        if (! $branch) {
            return false;
        }

        return $branch->tax_regime === TaxRegime::SimplesNacional->value
            || (bool) $branch->simples_hybrid
            || in_array((int) $branch->crt, [1, 2, 4], true);
    }

    private function simplesAnnex(?Branch $branch): ?string
    {
        if (! $this->isSimples($branch)) {
            return null;
        }

        $factorR = (float) ($branch?->simples_factor_r ?? 0);

        return $factorR >= FiscalRates::SIMPLES_FACTOR_R_THRESHOLD ? 'III' : 'V';
    }

    private function regimeSetting(?Branch $branch, int $year): ?TaxRegimeSetting
    {
        if (! $branch) {
            return null;
        }

        return TaxRegimeSetting::query()
            ->where('branch_id', $branch->id)
            ->where('transition_year', '<=', $year)
            ->orderByDesc('transition_year')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveTaxGroup(array $input): ?TaxGroup
    {
        if (isset($input['tax_group_id'])) {
            return TaxGroup::query()->with(self::taxGroupRuleRelations())
                ->find($input['tax_group_id']);
        }

        if (($document = $input['commercial_document'] ?? null) instanceof CommercialDocument) {
            $document->loadMissing('items.product.defaultTaxGroup');
            $productGroup = $document->items->first()?->product?->defaultTaxGroup;
            if ($productGroup) {
                $productGroup->load(self::taxGroupRuleRelations());

                return $productGroup;
            }
        }

        if (isset($input['operation_nature_id'])) {
            $nature = OperationNature::query()->with('taxGroup.icmsRules')->find($input['operation_nature_id']);
            if ($nature?->taxGroup) {
                $nature->taxGroup->load(self::taxGroupRuleRelations());

                return $nature->taxGroup;
            }
        }

        return TaxGroup::query()->where('is_default', true)->where('active', true)->first();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<string, mixed>  $input
     */
    private function resolveDfeType(bool $isShipment, bool $isReturn, array $lines, array $input): string
    {
        if ($isShipment || $isReturn || $this->hasType($lines, LineType::Goods)) {
            return ($input['presencial_sale'] ?? false) ? 'nfce' : 'nfe';
        }

        return 'nfse';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveOperationNature(array $input): ?OperationNature
    {
        if (! isset($input['operation_nature_id'])) {
            return null;
        }

        return OperationNature::query()->find($input['operation_nature_id']);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolvePartner(array $input): ?Partner
    {
        if (($input['partner'] ?? null) instanceof Partner) {
            return $input['partner'];
        }

        if (isset($input['partner_id'])) {
            return Partner::query()->find($input['partner_id']);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function resolveBranch(array $input): ?Branch
    {
        if (($input['branch'] ?? null) instanceof Branch) {
            return $input['branch'];
        }

        if (isset($input['branch_id'])) {
            return Branch::query()->find($input['branch_id']);
        }

        return Branch::query()->where('is_main', true)->first();
    }

    /**
     * @return list<string>
     */
    private static function taxGroupRuleRelations(): array
    {
        return [
            'icmsRules.operationNatures',
            'ipiRules.operationNatures',
            'pisRules.operationNatures',
            'cofinsRules.operationNatures',
            'ibsCbsRules.operationNatures',
        ];
    }
}
