<?php

namespace App\Ai\Support;

use App\Models\Ncm;
use App\Models\ProductCategory;
use App\Models\ProductUnit;

class ProductLookupResolver
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolve(array $payload): array
    {
        $unresolved = [];

        if (isset($payload['category_name']) && ! isset($payload['category_id'])) {
            $category = ProductCategory::query()
                ->where('name', 'like', '%'.trim((string) $payload['category_name']).'%')
                ->first();

            if ($category) {
                $payload['category_id'] = $category->id;
            } else {
                $unresolved[] = "Categoria não encontrada: {$payload['category_name']}";
            }

            unset($payload['category_name']);
        }

        if (isset($payload['ncm_code']) && ! isset($payload['ncm_id'])) {
            $code = preg_replace('/\D/', '', (string) $payload['ncm_code']) ?? '';
            $ncm = Ncm::query()->where('code', $code)->first();

            if ($ncm) {
                $payload['ncm_id'] = $ncm->id;
            } else {
                $unresolved[] = "NCM não encontrado: {$payload['ncm_code']}";
            }

            unset($payload['ncm_code']);
        }

        foreach (['unit', 'sale_unit'] as $unitField) {
            if (! isset($payload[$unitField])) {
                continue;
            }

            $code = strtoupper(trim((string) $payload[$unitField]));

            if ($code === '') {
                continue;
            }

            $exists = ProductUnit::query()->where('code', $code)->where('active', true)->exists();

            if (! $exists) {
                $unresolved[] = "Unidade não cadastrada: {$code}";
            } else {
                $payload[$unitField] = $code;
            }
        }

        return [
            'payload' => $payload,
            'unresolved' => $unresolved,
        ];
    }
}
