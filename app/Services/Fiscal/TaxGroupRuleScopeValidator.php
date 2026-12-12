<?php

namespace App\Services\Fiscal;

use Illuminate\Contracts\Validation\Validator;

final class TaxGroupRuleScopeValidator
{
    /**
     * @param  array<string, mixed>  $input
     */
    public static function validateOverlaps(Validator $validator, array $input): void
    {
        self::validateCollection($validator, 'ipi_scoped_rules', $input['ipi_scoped_rules'] ?? null, 'IPI');
        self::validateCollection($validator, 'pis_scoped_rules', $input['pis_scoped_rules'] ?? null, 'PIS');
        self::validateCollection($validator, 'cofins_scoped_rules', $input['cofins_scoped_rules'] ?? null, 'COFINS');
        self::validateCollection($validator, 'ibs_cbs_scoped_rules', $input['ibs_cbs_scoped_rules'] ?? null, 'IBS/CBS');
        self::validateCollection($validator, 'icms_scoped_rules', $input['icms_scoped_rules'] ?? null, 'ICMS');
        self::validateStateRules($validator, $input['state_rules'] ?? null);
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    private static function validateCollection(Validator $validator, string $prefix, ?array $rows, string $label): void
    {
        if ($rows === null) {
            return;
        }

        self::assertNoOverlap($validator, $prefix, $rows, $label, stateCode: null);
    }

    /**
     * @param  list<array<string, mixed>>|null  $rows
     */
    private static function validateStateRules(Validator $validator, ?array $rows): void
    {
        if ($rows === null) {
            return;
        }

        $grouped = collect($rows)->groupBy(
            fn (array $row) => strtoupper((string) ($row['state_code'] ?? '')).'|'.(string) ($row['branch_id'] ?? ''),
        );

        foreach ($grouped as $key => $items) {
            [$stateCode] = explode('|', (string) $key, 2);
            self::assertNoOverlap($validator, 'state_rules', $items->all(), "ICMS UF {$stateCode}", $stateCode);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function assertNoOverlap(
        Validator $validator,
        string $prefix,
        array $rows,
        string $label,
        ?string $stateCode,
    ): void {
        $branchAnyNature = [];

        foreach ($rows as $index => $row) {
            $branchKey = (string) ($row['branch_id'] ?? '');
            $natureIds = collect($row['operation_nature_ids'] ?? [])
                ->filter(fn ($id) => filled($id))
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            if ($branchKey === '') {
                if ($prefix !== 'state_rules') {
                    $validator->errors()->add(
                        "{$prefix}.{$index}.branch_id",
                        "{$label}: informe a filial emitente.",
                    );
                }

                continue;
            }

            if ($natureIds === []) {
                if (isset($branchAnyNature[$branchKey])) {
                    $validator->errors()->add(
                        "{$prefix}.{$index}",
                        "{$label}: já existe configuração para todas as naturezas nesta filial.",
                    );
                }
                $branchAnyNature[$branchKey] = true;

                continue;
            }

            foreach ($rows as $otherIndex => $other) {
                if ($otherIndex === $index) {
                    continue;
                }

                if ((string) ($other['branch_id'] ?? '') !== $branchKey) {
                    continue;
                }

                if ($stateCode !== null
                    && strtoupper((string) ($other['state_code'] ?? '')) !== strtoupper((string) ($row['state_code'] ?? ''))) {
                    continue;
                }

                $otherNatureIds = collect($other['operation_nature_ids'] ?? [])
                    ->map(fn ($id) => (string) $id)
                    ->all();

                if ($otherNatureIds === []) {
                    $validator->errors()->add(
                        "{$prefix}.{$index}",
                        "{$label}: conflita com configuração sem naturezas na mesma filial.",
                    );

                    break;
                }

                $overlap = array_intersect($natureIds, $otherNatureIds);
                if ($overlap !== []) {
                    $validator->errors()->add(
                        "{$prefix}.{$index}",
                        "{$label}: natureza de operação repetida na mesma filial.",
                    );

                    break;
                }
            }
        }
    }
}
