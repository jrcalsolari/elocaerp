<?php

namespace App\Support\Fiscal;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Escolhe a configuração tributária mais específica para filial emitente e natureza da operação.
 */
final class TaxRuleResolver
{
    /**
     * @template T of Model
     *
     * @param  Collection<int, T>  $rules
     * @return T|null
     */
    public static function resolve(Collection $rules, ?string $branchId, ?string $operationNatureId): ?Model
    {
        if ($rules->isEmpty()) {
            return null;
        }

        $rules->loadMissing('operationNatures');

        $candidates = collect([
            fn () => self::matchBranchNature($rules, $branchId, $operationNatureId),
            fn () => self::matchBranchAnyNature($rules, $branchId),
            fn () => self::matchAllBranchesNature($rules, $operationNatureId),
            fn () => self::matchGeneral($rules),
        ]);

        foreach ($candidates as $matcher) {
            $rule = $matcher();
            if ($rule !== null) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, Model>  $rules
     */
    private static function matchBranchNature(Collection $rules, ?string $branchId, ?string $operationNatureId): ?Model
    {
        if ($branchId === null || $branchId === '' || $operationNatureId === null || $operationNatureId === '') {
            return null;
        }

        return $rules->first(
            fn (Model $rule): bool => (string) $rule->getAttribute('branch_id') === $branchId
                && self::ruleIncludesNature($rule, $operationNatureId),
        );
    }

    /**
     * @param  Collection<int, Model>  $rules
     */
    private static function matchBranchAnyNature(Collection $rules, ?string $branchId): ?Model
    {
        if ($branchId === null || $branchId === '') {
            return null;
        }

        return $rules->first(
            fn (Model $rule): bool => (string) $rule->getAttribute('branch_id') === $branchId
                && self::ruleAppliesToAllNatures($rule),
        );
    }

    /**
     * @param  Collection<int, Model>  $rules
     */
    private static function matchAllBranchesNature(Collection $rules, ?string $operationNatureId): ?Model
    {
        if ($operationNatureId === null || $operationNatureId === '') {
            return null;
        }

        return $rules->first(
            fn (Model $rule): bool => blank($rule->getAttribute('branch_id'))
                && self::ruleIncludesNature($rule, $operationNatureId),
        );
    }

    /**
     * @param  Collection<int, Model>  $rules
     */
    private static function matchGeneral(Collection $rules): ?Model
    {
        return $rules->first(
            fn (Model $rule): bool => blank($rule->getAttribute('branch_id'))
                && self::ruleAppliesToAllNatures($rule),
        );
    }

    private static function ruleAppliesToAllNatures(Model $rule): bool
    {
        if (method_exists($rule, 'appliesToAllNatures')) {
            return $rule->appliesToAllNatures();
        }

        $natures = $rule->relationLoaded('operationNatures')
            ? $rule->getRelation('operationNatures')
            : collect();

        return $natures->count() === 0;
    }

    private static function ruleIncludesNature(Model $rule, string $operationNatureId): bool
    {
        if (self::ruleAppliesToAllNatures($rule)) {
            return false;
        }

        $natures = $rule->relationLoaded('operationNatures')
            ? $rule->getRelation('operationNatures')
            : collect();

        return $natures->contains(
            fn ($nature) => (string) ($nature->id ?? $nature) === $operationNatureId,
        );
    }
}
