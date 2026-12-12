<?php

namespace App\Ai\Support;

use App\Models\Branch;
use App\Models\OperationNature;

class TaxGroupLookupResolver
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: array<string, mixed>, errors: array<int, string>}
     */
    public function resolve(array $payload): array
    {
        $errors = [];

        foreach ([
            'icms_scoped_rules',
            'ipi_scoped_rules',
            'pis_scoped_rules',
            'cofins_scoped_rules',
            'ibs_cbs_scoped_rules',
            'state_rules',
        ] as $key) {
            if (! isset($payload[$key]) || ! is_array($payload[$key])) {
                continue;
            }

            $payload[$key] = collect($payload[$key])
                ->map(function (array $row, int $index) use (&$errors, $key) {
                    return $this->resolveRow($row, $errors, "{$key}.{$index}");
                })
                ->all();
        }

        return ['payload' => $payload, 'errors' => $errors];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, string>  $errors
     * @return array<string, mixed>
     */
    private function resolveRow(array $row, array &$errors, string $path): array
    {
        if (! isset($row['branch_id']) && isset($row['branch_name'])) {
            $name = trim((string) $row['branch_name']);
            $matches = Branch::query()
                ->where(function ($builder) use ($name) {
                    $builder->where('name', 'like', "%{$name}%")
                        ->orWhere('trade_name', 'like', "%{$name}%");
                })
                ->limit(2)
                ->get(['id', 'name']);

            if ($matches->count() === 1) {
                $row['branch_id'] = $matches->first()->id;
            } elseif ($matches->isEmpty()) {
                $errors[] = "Filial não encontrada ({$path}): {$name}";
            } else {
                $errors[] = "Filial ambígua ({$path}): {$name}";
            }

            unset($row['branch_name']);
        }

        if (isset($row['operation_nature_names']) && is_array($row['operation_nature_names'])) {
            $resolvedIds = [];
            foreach ($row['operation_nature_names'] as $natureName) {
                $name = trim((string) $natureName);
                if ($name === '') {
                    continue;
                }

                $matches = OperationNature::query()
                    ->where('active', true)
                    ->where('name', 'like', "%{$name}%")
                    ->limit(2)
                    ->get(['id', 'name']);

                if ($matches->count() === 1) {
                    $resolvedIds[] = $matches->first()->id;
                } elseif ($matches->isEmpty()) {
                    $errors[] = "Natureza não encontrada ({$path}): {$name}";
                } else {
                    $errors[] = "Natureza ambígua ({$path}): {$name}";
                }
            }

            $row['operation_nature_ids'] = array_values(array_unique(array_merge(
                $row['operation_nature_ids'] ?? [],
                $resolvedIds,
            )));
            unset($row['operation_nature_names']);
        }

        return $row;
    }
}
