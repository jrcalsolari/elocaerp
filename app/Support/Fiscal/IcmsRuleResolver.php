<?php

namespace App\Support\Fiscal;

use App\Models\TaxGroup;
use App\Models\TaxGroupIcmsRule;
use Illuminate\Support\Collection;

/**
 * Cadeia de ICMS do grupo tributário: a regra padrão vale primeiro
 * e a regra da UF destino só substitui os campos preenchidos.
 */
final class IcmsRuleResolver
{
    /**
     * @var list<string>
     */
    private const STATE_OVERRIDE_FIELDS = [
        'cst',
        'origin',
        'bc_modality',
        'bc_reduction_percent',
        'rate_percent',
        'fcp_rate',
        'deferral_percent',
        'st_bc_modality',
        'st_bc_reduction',
        'st_mva_percent',
        'st_rate',
        'fcp_st_rate',
        'difal_bc_mode',
    ];

    public static function resolve(
        ?TaxGroup $taxGroup,
        ?string $stateCode,
        ?string $branchId = null,
        ?string $operationNatureId = null,
    ): ?TaxGroupIcmsRule {
        if (! $taxGroup) {
            return null;
        }

        $taxGroup->loadMissing(['icmsRules.operationNatures']);

        $defaultRules = $taxGroup->icmsRules->filter(
            fn (TaxGroupIcmsRule $rule): bool => blank($rule->state_code),
        );
        $default = TaxRuleResolver::resolve($defaultRules, $branchId, $operationNatureId);

        $stateRules = self::stateRulesForDestination($taxGroup->icmsRules, $stateCode);
        $state = TaxRuleResolver::resolve($stateRules, $branchId, $operationNatureId);

        if (! $state) {
            return $default;
        }

        if (! $default) {
            return $state;
        }

        $merged = $default->replicate();
        foreach (self::STATE_OVERRIDE_FIELDS as $field) {
            $value = $state->getAttribute($field);
            if (! self::valueIsSet($value)) {
                continue;
            }

            $merged->setAttribute($field, $value);
        }
        $merged->state_code = $state->state_code;
        $merged->rule_scope = 'state';

        return $merged;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function payloadIsConfigured(array $payload): bool
    {
        foreach (self::STATE_OVERRIDE_FIELDS as $field) {
            if (! array_key_exists($field, $payload) || ! self::valueIsSet($payload[$field])) {
                continue;
            }

            if ($field === 'difal_bc_mode' && $payload[$field] === 'unica') {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * @param  Collection<int, TaxGroupIcmsRule>  $rules
     * @return Collection<int, TaxGroupIcmsRule>
     */
    private static function stateRulesForDestination(Collection $rules, ?string $stateCode): Collection
    {
        $stateCode = strtoupper(trim((string) $stateCode));
        if ($stateCode === '') {
            return collect();
        }

        return $rules->filter(
            fn (TaxGroupIcmsRule $rule): bool => strtoupper((string) $rule->state_code) === $stateCode
                && self::payloadIsConfigured($rule->only(self::STATE_OVERRIDE_FIELDS)),
        );
    }

    private static function valueIsSet(mixed $value): bool
    {
        if ($value === null) {
            return false;
        }

        if (is_string($value) && trim($value) === '') {
            return false;
        }

        return true;
    }
}
