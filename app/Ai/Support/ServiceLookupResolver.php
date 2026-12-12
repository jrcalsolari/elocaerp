<?php

namespace App\Ai\Support;

use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\ServiceActivity;

class ServiceLookupResolver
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

        if (! isset($payload['service_activity_id'])) {
            $activitySearch = $payload['service_activity']
                ?? $payload['service_activity_name']
                ?? $payload['service_code']
                ?? null;

            if ($activitySearch !== null && trim((string) $activitySearch) !== '') {
                $term = trim((string) $activitySearch);
                $activity = ServiceActivity::query()
                    ->where(function ($builder) use ($term) {
                        $builder->where('service_code', $term)
                            ->orWhere('description', 'like', "%{$term}%");
                    })
                    ->first();

                if ($activity) {
                    $payload['service_activity_id'] = $activity->id;
                } else {
                    $unresolved[] = "Atividade de serviço não encontrada: {$term}";
                }
            }
        }

        unset($payload['service_activity'], $payload['service_activity_name']);

        if (isset($payload['service_code']) && ! isset($payload['service_activity_id'])) {
            $code = trim((string) $payload['service_code']);
            $activity = ServiceActivity::query()->where('service_code', $code)->first();

            if ($activity) {
                $payload['service_activity_id'] = $activity->id;
            } else {
                $unresolved[] = "Atividade LC 116 não encontrada: {$code}";
            }
        }

        unset($payload['service_code']);

        if (isset($payload['unit'])) {
            $code = strtoupper(trim((string) $payload['unit']));

            if ($code === '') {
                unset($payload['unit']);
            } else {
                $exists = ProductUnit::query()->where('code', $code)->where('active', true)->exists();

                if (! $exists) {
                    $unresolved[] = "Unidade não cadastrada: {$code}";
                } else {
                    $payload['unit'] = $code;
                }
            }
        }

        return [
            'payload' => $payload,
            'unresolved' => $unresolved,
        ];
    }
}
