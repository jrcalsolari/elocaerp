<?php

namespace App\Services\Fiscal;

use App\Models\TaxGroup;
use App\Models\TaxGroupCofinsRule;
use App\Models\TaxGroupIbsCbsRule;
use App\Models\TaxGroupIcmsRule;
use App\Models\TaxGroupIpiRule;
use App\Models\TaxGroupPisRule;
use App\Support\Fiscal\IcmsRuleResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class TaxGroupRulesService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function sync(TaxGroup $taxGroup, array $payload): void
    {
        if (isset($payload['icms'])) {
            $natureIds = $payload['icms']['operation_nature_ids'] ?? [];
            $icmsData = Arr::except($payload['icms'], ['operation_nature_ids', 'operation_nature_scope']);

            $rule = $taxGroup->icmsRules()->updateOrCreate(
                [
                    'state_code' => null,
                    'rule_scope' => 'default',
                    'branch_id' => null,
                ],
                self::normalizeIcmsPayload($icmsData),
            );

            self::syncNaturePivot($rule, $natureIds);
        }

        if (array_key_exists('icms_scoped_rules', $payload)) {
            $this->replaceScopedIcmsDefaultRules($taxGroup, $payload['icms_scoped_rules'] ?? []);
        }

        if (isset($payload['ipi'])) {
            $this->syncGeneralSimpleRule($taxGroup, TaxGroupIpiRule::class, 'ipiRules', $payload['ipi']);
        }

        if (array_key_exists('ipi_scoped_rules', $payload)) {
            $this->replaceScopedRules($taxGroup, TaxGroupIpiRule::class, 'ipiRules', $payload['ipi_scoped_rules'] ?? []);
        }

        if (isset($payload['pis'])) {
            $this->syncGeneralSimpleRule($taxGroup, TaxGroupPisRule::class, 'pisRules', $payload['pis']);
        }

        if (array_key_exists('pis_scoped_rules', $payload)) {
            $this->replaceScopedRules($taxGroup, TaxGroupPisRule::class, 'pisRules', $payload['pis_scoped_rules'] ?? []);
        }

        if (isset($payload['cofins'])) {
            $this->syncGeneralSimpleRule($taxGroup, TaxGroupCofinsRule::class, 'cofinsRules', $payload['cofins']);
        }

        if (array_key_exists('cofins_scoped_rules', $payload)) {
            $this->replaceScopedRules($taxGroup, TaxGroupCofinsRule::class, 'cofinsRules', $payload['cofins_scoped_rules'] ?? []);
        }

        if (isset($payload['ibs_cbs'])) {
            $this->syncGeneralSimpleRule(
                $taxGroup,
                TaxGroupIbsCbsRule::class,
                'ibsCbsRules',
                self::normalizeIbsCbsPayload($payload['ibs_cbs']),
            );
        }

        if (array_key_exists('ibs_cbs_scoped_rules', $payload)) {
            $normalized = collect($payload['ibs_cbs_scoped_rules'] ?? [])
                ->map(fn (array $row) => self::normalizeIbsCbsRow($row))
                ->all();
            $this->replaceScopedRules($taxGroup, TaxGroupIbsCbsRule::class, 'ibsCbsRules', $normalized);
        }

        if (array_key_exists('state_rules', $payload) && is_array($payload['state_rules'])) {
            $this->replaceStateRules($taxGroup, $payload['state_rules']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function emptyFormPayload(): array
    {
        return [
            'icms' => [],
            'icms_scoped_rules' => [],
            'ipi' => [],
            'ipi_scoped_rules' => [],
            'pis' => [],
            'pis_scoped_rules' => [],
            'cofins' => [],
            'cofins_scoped_rules' => [],
            'ibs_cbs' => [],
            'ibs_cbs_scoped_rules' => [],
            'state_rules' => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toFormPayload(TaxGroup $taxGroup): array
    {
        $taxGroup->load([
            'icmsRules.operationNatures',
            'ipiRules.operationNatures',
            'pisRules.operationNatures',
            'cofinsRules.operationNatures',
            'ibsCbsRules.operationNatures',
        ]);

        $defaultIcms = $taxGroup->icmsRules->first(
            fn (TaxGroupIcmsRule $rule): bool => blank($rule->state_code) && blank($rule->branch_id),
        );

        return [
            'icms' => array_merge(
                collect($defaultIcms?->only(self::icmsFormFields()) ?? [])->all(),
                [
                    'operation_nature_ids' => $defaultIcms?->operationNatures->pluck('id')->all() ?? [],
                ],
            ),
            'icms_scoped_rules' => $taxGroup->icmsRules
                ->filter(fn (TaxGroupIcmsRule $rule): bool => blank($rule->state_code) && filled($rule->branch_id))
                ->values()
                ->map(fn (TaxGroupIcmsRule $rule) => self::icmsRuleToForm($rule))
                ->all(),
            'ipi' => $this->generalRuleToForm(
                $taxGroup->ipiRules->first(fn (TaxGroupIpiRule $rule) => blank($rule->branch_id)),
                self::ipiFormFields(),
            ),
            'ipi_scoped_rules' => $this->scopedRulesToForm($taxGroup->ipiRules, self::ipiFormFields()),
            'pis' => $this->generalRuleToForm(
                $taxGroup->pisRules->first(fn (TaxGroupPisRule $rule) => blank($rule->branch_id)),
                self::pisFormFields(),
            ),
            'pis_scoped_rules' => $this->scopedRulesToForm($taxGroup->pisRules, self::pisFormFields()),
            'cofins' => $this->generalRuleToForm(
                $taxGroup->cofinsRules->first(fn (TaxGroupCofinsRule $rule) => blank($rule->branch_id)),
                self::cofinsFormFields(),
            ),
            'cofins_scoped_rules' => $this->scopedRulesToForm($taxGroup->cofinsRules, self::cofinsFormFields()),
            'ibs_cbs' => self::normalizeIbsCbsPayload(
                $this->generalRuleToForm(
                    $taxGroup->ibsCbsRules->first(fn (TaxGroupIbsCbsRule $rule) => blank($rule->branch_id)),
                    self::ibsFormFields(),
                ),
            ),
            'ibs_cbs_scoped_rules' => $this->scopedRulesToForm(
                $taxGroup->ibsCbsRules,
                self::ibsFormFields(),
                normalizeIbs: true,
            ),
            'state_rules' => $taxGroup->icmsRules
                ->filter(fn (TaxGroupIcmsRule $rule): bool => filled($rule->state_code)
                    && IcmsRuleResolver::payloadIsConfigured($rule->attributesToArray()))
                ->values()
                ->map(fn (TaxGroupIcmsRule $rule) => self::icmsRuleToForm($rule))
                ->all(),
        ];
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  array<string, mixed>  $data
     */
    private function syncGeneralSimpleRule(TaxGroup $taxGroup, string $modelClass, string $relation, array $data): void
    {
        $natureIds = $data['operation_nature_ids'] ?? [];
        $attributes = Arr::except($data, ['operation_nature_ids', 'operation_nature_scope']);

        /** @var Model|null $rule */
        $rule = $taxGroup->{$relation}()->whereNull('branch_id')->first();

        if ($rule) {
            $rule->update($attributes);
        } else {
            $rule = $taxGroup->{$relation}()->create(
                array_merge(['tax_group_id' => $taxGroup->id], $attributes),
            );
        }

        self::syncNaturePivot($rule, $natureIds);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function replaceScopedIcmsDefaultRules(TaxGroup $taxGroup, array $rows): void
    {
        $taxGroup->icmsRules()
            ->whereNull('state_code')
            ->where('rule_scope', 'default')
            ->whereNotNull('branch_id')
            ->delete();

        foreach ($rows as $row) {
            if (! self::scopedRowHasScope($row) || ! IcmsRuleResolver::payloadIsConfigured($row)) {
                continue;
            }

            $rule = $taxGroup->icmsRules()->create(array_merge(
                self::normalizeIcmsPayload($row),
                [
                    'rule_scope' => 'default',
                    'state_code' => null,
                    'branch_id' => $row['branch_id'] ?? null,
                ],
            ));

            self::syncNaturePivot($rule, $row['operation_nature_ids'] ?? []);
        }
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @param  list<array<string, mixed>>  $rows
     */
    private function replaceScopedRules(TaxGroup $taxGroup, string $modelClass, string $relation, array $rows): void
    {
        $taxGroup->{$relation}()->whereNotNull('branch_id')->delete();

        foreach ($rows as $row) {
            if (! self::scopedRowHasScope($row) || ! self::scopedRowIsConfigured($row)) {
                continue;
            }

            $attributes = Arr::except($row, ['branch_id', 'operation_nature_ids', 'id']);
            $rule = $taxGroup->{$relation}()->create(array_merge(
                $attributes,
                [
                    'tax_group_id' => $taxGroup->id,
                    'branch_id' => $row['branch_id'] ?? null,
                ],
            ));

            self::syncNaturePivot($rule, $row['operation_nature_ids'] ?? []);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function replaceStateRules(TaxGroup $taxGroup, array $rows): void
    {
        $taxGroup->icmsRules()->where('rule_scope', 'state')->delete();

        foreach ($rows as $stateRule) {
            $stateCode = strtoupper(trim((string) ($stateRule['state_code'] ?? '')));
            if ($stateCode === '' || ! IcmsRuleResolver::payloadIsConfigured($stateRule)) {
                continue;
            }

            $rule = $taxGroup->icmsRules()->create(array_merge(
                self::normalizeIcmsPayload($stateRule),
                [
                    'state_code' => $stateCode,
                    'rule_scope' => 'state',
                    'branch_id' => $stateRule['branch_id'] ?? null,
                ],
            ));

            self::syncNaturePivot($rule, $stateRule['operation_nature_ids'] ?? []);
        }
    }

    /**
     * @param  Model&object{operationNatures(): mixed}  $rule
     * @param  list<string>  $natureIds
     */
    private static function syncNaturePivot(Model $rule, array $natureIds): void
    {
        $ids = collect($natureIds)
            ->filter(fn ($id) => filled($id))
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $rule->operationNatures()->sync($ids);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function scopedRowHasScope(array $row): bool
    {
        return filled($row['branch_id'] ?? null);
    }

    /**
     * @param  list<string>  $fields
     * @return array<string, mixed>
     */
    private function generalRuleToForm(?Model $rule, array $fields): array
    {
        if (! $rule) {
            return ['operation_nature_ids' => []];
        }

        return array_merge(
            $rule->only($fields),
            ['operation_nature_ids' => $rule->relationLoaded('operationNatures')
                ? $rule->operationNatures->pluck('id')->all()
                : []],
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function scopedRowIsConfigured(array $row): bool
    {
        $ignore = ['branch_id', 'operation_nature_ids', 'id', 'branch_name', 'operation_nature_names'];

        foreach ($row as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }

            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    private static function icmsRuleToForm(TaxGroupIcmsRule $rule): array
    {
        return array_merge(
            $rule->only(array_merge(['state_code'], self::icmsFormFields())),
            [
                'id' => $rule->id,
                'branch_id' => $rule->branch_id,
                'operation_nature_ids' => $rule->operationNatures->pluck('id')->all(),
            ],
        );
    }

    /**
     * @param  iterable<int, Model>  $rules
     * @param  list<string>  $fields
     * @return list<array<string, mixed>>
     */
    private function scopedRulesToForm(iterable $rules, array $fields, bool $normalizeIbs = false): array
    {
        return collect($rules)
            ->filter(fn (Model $rule) => filled($rule->getAttribute('branch_id')))
            ->values()
            ->map(function (Model $rule) use ($fields, $normalizeIbs) {
                $data = array_merge(
                    $rule->only($fields),
                    [
                        'id' => $rule->id,
                        'branch_id' => $rule->branch_id,
                        'operation_nature_ids' => $rule->relationLoaded('operationNatures')
                            ? $rule->operationNatures->pluck('id')->all()
                            : [],
                    ],
                );

                return $normalizeIbs ? self::normalizeIbsCbsPayload($data) : $data;
            })
            ->all();
    }

    /**
     * @return list<string>
     */
    private static function icmsFormFields(): array
    {
        return [
            'cst', 'bc_reduction_percent', 'rate_percent', 'fcp_rate',
            'deferral_percent', 'st_mva_percent', 'st_rate', 'fcp_st_rate',
            'difal_bc_mode',
        ];
    }

    /**
     * @return list<string>
     */
    private static function ipiFormFields(): array
    {
        return ['cst', 'classification_code', 'calculation_type', 'rate_percent', 'rate_amount'];
    }

    /**
     * @return list<string>
     */
    private static function pisFormFields(): array
    {
        return ['cst', 'calculation_type', 'rate_percent', 'rate_amount'];
    }

    /**
     * @return list<string>
     */
    private static function cofinsFormFields(): array
    {
        return ['cst', 'calculation_type', 'rate_percent', 'rate_amount'];
    }

    /**
     * @return list<string>
     */
    private static function ibsFormFields(): array
    {
        return [
            'tax_classification', 'cst_code', 'class_trib_code', 'cst_reg', 'class_trib_reg', 'c_cred_pres',
            'cbs_rate', 'cbs_deferral_rate', 'cbs_reduction_rate',
            'ibs_state_rate', 'ibs_state_deferral', 'ibs_state_reduction',
            'ibs_municipal_rate', 'ibs_municipal_deferral', 'ibs_municipal_reduction', 'is_rate',
        ];
    }

    /**
     * @param  array<string, mixed>  $ibsCbs
     * @return array<string, mixed>
     */
    private static function normalizeIbsCbsPayload(array $ibsCbs): array
    {
        $cst = $ibsCbs['tax_classification'] ?? $ibsCbs['cst_code'] ?? null;
        if ($cst) {
            $ibsCbs['tax_classification'] = $cst;
            $ibsCbs['cst_code'] = $cst;
        }

        return $ibsCbs;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function normalizeIbsCbsRow(array $row): array
    {
        if (isset($row['ibs_cbs']) && is_array($row['ibs_cbs'])) {
            $row = array_merge($row, self::normalizeIbsCbsPayload($row['ibs_cbs']));
            unset($row['ibs_cbs']);
        }

        return self::normalizeIbsCbsPayload($row);
    }

    /**
     * @param  array<string, mixed>  $icms
     * @return array<string, mixed>
     */
    private static function normalizeIcmsPayload(array $icms): array
    {
        unset($icms['origin'], $icms['bc_modality'], $icms['interstate_rate_percent'], $icms['branch_id'], $icms['operation_nature_ids'], $icms['id']);

        $icms['interstate_rate_percent'] = null;

        return $icms;
    }
}
