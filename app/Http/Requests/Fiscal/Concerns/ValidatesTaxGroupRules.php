<?php

namespace App\Http\Requests\Fiscal\Concerns;

use App\Models\FiscalClassTrib;
use App\Services\Fiscal\TaxGroupRuleScopeValidator;
use App\Services\Fiscal\TaxSituationCodeCache;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

trait ValidatesTaxGroupRules
{
    /**
     * @return array<string, mixed>
     */
    protected function taxGroupRulesRules(): array
    {
        $codes = app(TaxSituationCodeCache::class);

        return [
            'icms' => ['nullable', 'array'],
            'icms.cst' => ['nullable', 'string', Rule::in($codes->codesFor('icms'))],
            'icms.bc_reduction_percent' => ['nullable', 'numeric', 'min:0'],
            'icms.rate_percent' => ['nullable', 'numeric', 'min:0'],
            'icms.fcp_rate' => ['nullable', 'numeric', 'min:0'],
            'icms.deferral_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'icms.st_mva_percent' => ['nullable', 'numeric', 'min:0'],
            'icms.st_rate' => ['nullable', 'numeric', 'min:0'],
            'icms.fcp_st_rate' => ['nullable', 'numeric', 'min:0'],
            'icms.difal_bc_mode' => ['nullable', 'string', Rule::in(['unica', 'dupla'])],
            'icms.operation_nature_ids' => ['nullable', 'array'],
            'icms.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'ipi' => ['nullable', 'array'],
            'ipi.cst' => ['nullable', 'string', Rule::in($codes->codesFor('ipi'))],
            'ipi.classification_code' => ['nullable', 'string', 'max:20'],
            'ipi.calculation_type' => ['nullable', 'string', Rule::in($codes->codesFor('calculation_type'))],
            'ipi.rate_percent' => ['nullable', 'numeric', 'min:0'],
            'ipi.rate_amount' => ['nullable', 'numeric', 'min:0'],
            'ipi.operation_nature_ids' => ['nullable', 'array'],
            'ipi.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'pis' => ['nullable', 'array'],
            'pis.cst' => ['nullable', 'string', Rule::in($codes->codesFor('pis'))],
            'pis.calculation_type' => ['nullable', 'string', Rule::in($codes->codesFor('calculation_type'))],
            'pis.rate_percent' => ['nullable', 'numeric', 'min:0'],
            'pis.rate_amount' => ['nullable', 'numeric', 'min:0'],
            'pis.operation_nature_ids' => ['nullable', 'array'],
            'pis.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'cofins' => ['nullable', 'array'],
            'cofins.cst' => ['nullable', 'string', Rule::in($codes->codesFor('cofins'))],
            'cofins.calculation_type' => ['nullable', 'string', Rule::in($codes->codesFor('calculation_type'))],
            'cofins.rate_percent' => ['nullable', 'numeric', 'min:0'],
            'cofins.rate_amount' => ['nullable', 'numeric', 'min:0'],
            'cofins.operation_nature_ids' => ['nullable', 'array'],
            'cofins.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'ibs_cbs' => ['nullable', 'array'],
            'ibs_cbs.tax_classification' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs.cst_code' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs.class_trib_code' => ['nullable', 'string', Rule::exists('central.fiscal_class_trib', 'code')],
            'ibs_cbs.cst_reg' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs.class_trib_reg' => ['nullable', 'string', Rule::exists('central.fiscal_class_trib', 'code')],
            'ibs_cbs.c_cred_pres' => ['nullable', 'string', Rule::exists('central.fiscal_cred_pres', 'code')],
            'ibs_cbs.cbs_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs.ibs_state_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs.ibs_municipal_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs.is_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs.operation_nature_ids' => ['nullable', 'array'],
            'ibs_cbs.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'state_rules' => ['nullable', 'array'],
            'state_rules.*.state_code' => ['nullable', 'string', 'size:2'],
            'state_rules.*.cst' => ['nullable', 'string', Rule::in($codes->codesFor('icms'))],
            'state_rules.*.rate_percent' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.bc_reduction_percent' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.difal_bc_mode' => ['nullable', 'string', Rule::in(['unica', 'dupla'])],
            'state_rules.*.deferral_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'state_rules.*.fcp_rate' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.fcp_st_rate' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.st_mva_percent' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.st_rate' => ['nullable', 'numeric', 'min:0'],
            'state_rules.*.branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')],
            'state_rules.*.operation_nature_ids' => ['nullable', 'array'],
            'state_rules.*.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            ...$this->scopedRuleFieldRules('icms_scoped_rules', $codes, 'icms'),
            ...$this->scopedRuleFieldRules('ipi_scoped_rules', $codes, 'ipi', includeIpiClassification: true),
            ...$this->scopedRuleFieldRules('pis_scoped_rules', $codes, 'pis'),
            ...$this->scopedRuleFieldRules('cofins_scoped_rules', $codes, 'cofins'),
            ...$this->scopedIbsRules($codes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function scopedRuleFieldRules(
        string $prefix,
        TaxSituationCodeCache $codes,
        string $taxType,
        bool $includeIpiClassification = false,
    ): array {
        $rules = [
            "{$prefix}" => ['nullable', 'array'],
            "{$prefix}.*.branch_id" => ['nullable', 'uuid', Rule::exists('branches', 'id')],
            "{$prefix}.*.operation_nature_ids" => ['nullable', 'array'],
            "{$prefix}.*.operation_nature_ids.*" => ['uuid', Rule::exists('operation_natures', 'id')],
            "{$prefix}.*.cst" => ['nullable', 'string', Rule::in($codes->codesFor($taxType))],
            "{$prefix}.*.rate_percent" => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.*.rate_amount" => ['nullable', 'numeric', 'min:0'],
            "{$prefix}.*.calculation_type" => ['nullable', 'string', Rule::in($codes->codesFor('calculation_type'))],
        ];

        if ($includeIpiClassification) {
            $rules["{$prefix}.*.classification_code"] = ['nullable', 'string', 'max:20'];
        }

        if ($taxType === 'icms') {
            $rules["{$prefix}.*.bc_reduction_percent"] = ['nullable', 'numeric', 'min:0'];
            $rules["{$prefix}.*.fcp_rate"] = ['nullable', 'numeric', 'min:0'];
            $rules["{$prefix}.*.deferral_percent"] = ['nullable', 'numeric', 'min:0', 'max:100'];
            $rules["{$prefix}.*.st_mva_percent"] = ['nullable', 'numeric', 'min:0'];
            $rules["{$prefix}.*.st_rate"] = ['nullable', 'numeric', 'min:0'];
            $rules["{$prefix}.*.fcp_st_rate"] = ['nullable', 'numeric', 'min:0'];
            $rules["{$prefix}.*.difal_bc_mode"] = ['nullable', 'string', Rule::in(['unica', 'dupla'])];
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    private function scopedIbsRules(TaxSituationCodeCache $codes): array
    {
        return [
            'ibs_cbs_scoped_rules' => ['nullable', 'array'],
            'ibs_cbs_scoped_rules.*.branch_id' => ['nullable', 'uuid', Rule::exists('branches', 'id')],
            'ibs_cbs_scoped_rules.*.operation_nature_ids' => ['nullable', 'array'],
            'ibs_cbs_scoped_rules.*.operation_nature_ids.*' => ['uuid', Rule::exists('operation_natures', 'id')],
            'ibs_cbs_scoped_rules.*.tax_classification' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs_scoped_rules.*.cst_code' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs_scoped_rules.*.class_trib_code' => ['nullable', 'string', Rule::exists('central.fiscal_class_trib', 'code')],
            'ibs_cbs_scoped_rules.*.cst_reg' => ['nullable', 'string', Rule::exists('central.fiscal_cst_ibs_cbs', 'code')],
            'ibs_cbs_scoped_rules.*.class_trib_reg' => ['nullable', 'string', Rule::exists('central.fiscal_class_trib', 'code')],
            'ibs_cbs_scoped_rules.*.c_cred_pres' => ['nullable', 'string', Rule::exists('central.fiscal_cred_pres', 'code')],
            'ibs_cbs_scoped_rules.*.cbs_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs_scoped_rules.*.ibs_state_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs_scoped_rules.*.ibs_municipal_rate' => ['nullable', 'numeric', 'min:0'],
            'ibs_cbs_scoped_rules.*.is_rate' => ['nullable', 'numeric', 'min:0'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $ibs = $this->input('ibs_cbs', []);
            $cst = $ibs['cst_code'] ?? $ibs['tax_classification'] ?? null;
            $classTrib = $ibs['class_trib_code'] ?? null;

            if ($cst xor $classTrib) {
                $validator->errors()->add('ibs_cbs.class_trib_code', 'Informe o par CST e cClassTrib (RN-FAT-15).');
            }

            if (! $cst || ! $classTrib) {
                return;
            }

            $catalog = FiscalClassTrib::query()
                ->where('code', $classTrib)
                ->where('cst_code', $cst)
                ->first();

            if (! $catalog) {
                $validator->errors()->add('ibs_cbs.class_trib_code', 'Par CST + cClassTrib incompatível (rejeição 1024).');

                return;
            }

            $indicators = $catalog->indicatorMap();

            if (($indicators['ind_gTribRegular'] ?? 0) === 1) {
                if (empty($ibs['cst_reg']) || empty($ibs['class_trib_reg'])) {
                    $validator->errors()->add('ibs_cbs.cst_reg', 'gTribRegular exige CSTReg e cClassTribReg.');
                }
            } elseif (! empty($ibs['cst_reg']) || ! empty($ibs['class_trib_reg'])) {
                $validator->errors()->add('ibs_cbs.cst_reg', 'gTribRegular vedado para este cClassTrib.');
            }

            if (($indicators['ind_gCredPresOper'] ?? 0) === 0 && ! empty($ibs['c_cred_pres'])) {
                $validator->errors()->add('ibs_cbs.c_cred_pres', 'Crédito presumido vedado para este cClassTrib.');
            }

            if (! $catalog->ind_nfse && ! $catalog->ind_nfe && ! $catalog->ind_nfce) {
                $validator->errors()->add('ibs_cbs.class_trib_code', 'cClassTrib sem DFe aplicável (indNFe/indNFCe/indNFSe).');
            }

            TaxGroupRuleScopeValidator::validateOverlaps($validator, $this->all());
        });
    }

    /**
     * @return array<string, string>
     */
    protected function taxGroupRulesMessages(): array
    {
        return [
            'icms.cst.in' => 'Selecione um CST/CSOSN de ICMS válido.',
            'ipi.cst.in' => 'Selecione um CST de IPI válido.',
            'ipi.calculation_type.in' => 'Selecione um tipo de cálculo válido.',
            'pis.cst.in' => 'Selecione um CST de PIS válido.',
            'pis.calculation_type.in' => 'Selecione um tipo de cálculo válido.',
            'cofins.cst.in' => 'Selecione um CST de COFINS válido.',
            'cofins.calculation_type.in' => 'Selecione um tipo de cálculo válido.',
            'ibs_cbs.tax_classification.exists' => 'Selecione um CST IBS/CBS válido.',
            'ibs_cbs.cst_code.exists' => 'Selecione um CST IBS/CBS válido.',
            'ibs_cbs.class_trib_code.exists' => 'Selecione uma classificação tributária (cClassTrib) válida.',
            'ibs_cbs.class_trib_reg.exists' => 'Selecione uma classificação tributária regular (cClassTribReg) válida.',
            'state_rules.*.cst.in' => 'Selecione um CST/CSOSN de ICMS válido.',
        ];
    }
}
