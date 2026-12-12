<?php

namespace App\Ai\Support;

use App\Models\Branch;

class WarehouseLookupResolver
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{payload: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolve(array $payload): array
    {
        $unresolved = [];

        if (! isset($payload['branch_id']) && isset($payload['branch_name'])) {
            $name = trim((string) $payload['branch_name']);
            $branch = Branch::query()
                ->where('active', true)
                ->where(function ($builder) use ($name) {
                    $builder->where('name', 'like', "%{$name}%")
                        ->orWhere('trade_name', 'like', "%{$name}%");
                })
                ->first();

            if ($branch) {
                $payload['branch_id'] = $branch->id;
            } else {
                $unresolved[] = "Filial não encontrada: {$payload['branch_name']}";
            }

            unset($payload['branch_name']);
        }

        if (! isset($payload['branch_id'])) {
            $activeBranches = Branch::query()->where('active', true)->orderBy('name')->get(['id', 'name']);

            if ($activeBranches->count() === 1) {
                $payload['branch_id'] = $activeBranches->first()->id;
            }
        }

        if (isset($payload['code'])) {
            $payload['code'] = strtoupper(trim((string) $payload['code']));
        }

        return [
            'payload' => $payload,
            'unresolved' => $unresolved,
        ];
    }

    /**
     * @param  array<string, mixed>  $lookups
     * @return array{resolved: array<string, mixed>, unresolved: array<int, string>}
     */
    public function resolveFromToolInput(array $lookups): array
    {
        $result = $this->resolve($lookups);

        return [
            'resolved' => $result['payload'],
            'unresolved' => $result['unresolved'],
        ];
    }
}
