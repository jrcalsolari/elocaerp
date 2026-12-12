<?php

namespace App\Ai\Support;

use App\Models\FiscalCfop;
use App\Models\TaxGroup;

class OperationNatureLookupResolver
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolve(array $payload): array
    {
        $unresolved = [];

        if (isset($payload['tax_group_name']) && ! isset($payload['tax_group_id'])) {
            $name = trim((string) $payload['tax_group_name']);
            $group = TaxGroup::query()
                ->where('active', true)
                ->where('name', 'like', '%'.$name.'%')
                ->orderByRaw('CASE WHEN name = ? THEN 0 ELSE 1 END', [$name])
                ->first();

            if ($group) {
                $payload['tax_group_id'] = $group->id;
            } else {
                $unresolved[] = "Grupo tributário não encontrado: {$name}";
            }

            unset($payload['tax_group_name']);
        }

        foreach (['cfop_internal', 'cfop_interstate'] as $field) {
            if (! isset($payload[$field])) {
                continue;
            }

            $code = preg_replace('/\D/', '', (string) $payload[$field]) ?? '';

            if ($code === '') {
                continue;
            }

            $exists = FiscalCfop::query()->where('active', true)->where('code', $code)->exists();

            if (! $exists) {
                $unresolved[] = "CFOP inválido ou inativo: {$payload[$field]}";
            } else {
                $payload[$field] = $code;
            }
        }

        return [
            'payload' => $payload,
            'unresolved' => $unresolved,
        ];
    }
}
