<?php

declare(strict_types=1);

namespace App\Services\Activation;

use App\Models\TaxGroup;
use Illuminate\Support\Collection;

/**
 * Reaproveita grupo existente só quando o perfil pedido cabe no cadastro:
 * ICMS padrão, ICMS por UF, IPI, PIS, COFINS e IBS/CBS.
 */
final class ActivationTaxGroupMatchService
{
    /**
     * @param  array<string, mixed>  $xmlHints
     */
    public function findMatchingGroup(array $xmlHints): ?TaxGroup
    {
        $icms = is_array($xmlHints['icms'] ?? null) ? $xmlHints['icms'] : [];
        $cst = $this->normalizeCst($icms['cst'] ?? $xmlHints['cst'] ?? $xmlHints['cst_icms'] ?? null);
        $rate = $this->normalizeRate($icms['rate_percent'] ?? $xmlHints['rate'] ?? $xmlHints['rate_percent'] ?? null);
        $ipi = $this->block($xmlHints, 'ipi');
        $pis = $this->block($xmlHints, 'pis');
        $cofins = $this->block($xmlHints, 'cofins');
        $ibs = $this->block($xmlHints, 'ibs_cbs');
        $stateRules = is_array($xmlHints['state_rules'] ?? null) ? $xmlHints['state_rules'] : [];

        if ($cst === null && $rate === null && $ipi === null && $pis === null && $cofins === null && $ibs === null && $stateRules === []) {
            return null;
        }

        /** @var Collection<int, TaxGroup> $groups */
        $groups = TaxGroup::query()
            ->where('active', true)
            ->with(['icmsRules', 'ipiRules', 'pisRules', 'cofinsRules', 'ibsCbsRules'])
            ->orderByDesc('is_default')
            ->get();

        foreach ($groups as $group) {
            if (! $this->icmsMatches($group, $cst, $rate)) {
                continue;
            }

            if (! $this->simpleMatches($group->ipiRules, $ipi, true)) {
                continue;
            }

            if (! $this->simpleMatches($group->pisRules, $pis)) {
                continue;
            }

            if (! $this->simpleMatches($group->cofinsRules, $cofins)) {
                continue;
            }

            if (! $this->ibsMatches($group, $ibs)) {
                continue;
            }

            if (! $this->stateRulesMatch($group, $stateRules)) {
                continue;
            }

            return $group;
        }

        return null;
    }

    private function icmsMatches(TaxGroup $group, ?string $cst, ?float $rate): bool
    {
        if ($cst === null && $rate === null) {
            return true;
        }

        $rule = $group->icmsRules->first(
            fn ($candidate): bool => $candidate->branch_id === null && blank($candidate->state_code),
        );

        if ($rule === null) {
            return false;
        }

        $cstMatch = $cst === null || $this->normalizeCst($rule->cst) === $cst;
        $ruleRate = $this->normalizeRate($rule->rate_percent) ?? 0.0;
        $rateMatch = $rate === null || abs($ruleRate - $rate) < 0.011;

        return $cstMatch && $rateMatch;
    }

    /**
     * @param  Collection<int, mixed>  $rules
     * @param  array<string, mixed>|null  $expected
     */
    private function simpleMatches(Collection $rules, ?array $expected, bool $classification = false): bool
    {
        if ($expected === null) {
            return true;
        }

        $rule = $rules->first(fn ($candidate): bool => $candidate->branch_id === null);

        if ($rule === null) {
            return false;
        }

        if ($this->normalizeCst($rule->cst) !== $this->normalizeCst($expected['cst'] ?? null)) {
            return false;
        }

        $expectedRate = $this->normalizeRate($expected['rate_percent'] ?? null) ?? 0.0;
        $ruleRate = $this->normalizeRate($rule->rate_percent) ?? 0.0;

        if (abs($ruleRate - $expectedRate) >= 0.011) {
            return false;
        }

        if (! $classification) {
            return true;
        }

        $expectedCode = trim((string) ($expected['classification_code'] ?? ''));

        if ($expectedCode === '') {
            return true;
        }

        return trim((string) ($rule->classification_code ?? '')) === $expectedCode;
    }

    /**
     * @param  array<string, mixed>|null  $expected
     */
    private function ibsMatches(TaxGroup $group, ?array $expected): bool
    {
        if ($expected === null) {
            return true;
        }

        $rule = $group->ibsCbsRules->first(fn ($candidate): bool => $candidate->branch_id === null);

        if ($rule === null) {
            return false;
        }

        $expectedCst = trim((string) ($expected['cst_code'] ?? $expected['tax_classification'] ?? ''));
        $expectedClass = trim((string) ($expected['class_trib_code'] ?? ''));

        if ($expectedCst !== '' && trim((string) $rule->cst_code) !== $expectedCst) {
            return false;
        }

        if ($expectedClass !== '' && trim((string) $rule->class_trib_code) !== $expectedClass) {
            return false;
        }

        foreach (['cbs_rate', 'ibs_state_rate', 'ibs_municipal_rate'] as $field) {
            if (! array_key_exists($field, $expected) || $expected[$field] === null) {
                continue;
            }

            $expectedRate = $this->normalizeRate($expected[$field]) ?? 0.0;
            $ruleRate = $this->normalizeRate($rule->{$field}) ?? 0.0;

            if (abs($ruleRate - $expectedRate) >= 0.011) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array<string, mixed>>  $stateRules
     */
    private function stateRulesMatch(TaxGroup $group, array $stateRules): bool
    {
        foreach ($stateRules as $expected) {
            if (! is_array($expected)) {
                continue;
            }

            $state = strtoupper(trim((string) ($expected['state_code'] ?? '')));

            if ($state === '') {
                continue;
            }

            $rule = $group->icmsRules->first(
                fn ($candidate): bool => $candidate->branch_id === null
                    && strtoupper((string) $candidate->state_code) === $state,
            );

            if ($rule === null) {
                return false;
            }

            $expectedCst = $this->normalizeCst($expected['cst'] ?? null);

            if ($expectedCst !== null && $this->normalizeCst($rule->cst) !== $expectedCst) {
                return false;
            }

            if (! array_key_exists('rate_percent', $expected) || $expected['rate_percent'] === null) {
                continue;
            }

            $expectedRate = $this->normalizeRate($expected['rate_percent']) ?? 0.0;
            $ruleRate = $this->normalizeRate($rule->rate_percent) ?? 0.0;

            if (abs($ruleRate - $expectedRate) >= 0.011) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $hints
     * @return array<string, mixed>|null
     */
    private function block(array $hints, string $key): ?array
    {
        $block = $hints[$key] ?? null;

        return is_array($block) && $block !== [] ? $block : null;
    }

    private function normalizeCst(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return str_pad((string) $value, 2, '0', STR_PAD_LEFT);
    }

    private function normalizeRate(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }
}
