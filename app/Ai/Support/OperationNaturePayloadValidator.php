<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreOperationNatureRequest;
use App\Http\Requests\Fiscal\UpdateOperationNatureRequest;
use App\Models\TaxGroup;
use Illuminate\Support\Facades\Validator;

class OperationNaturePayloadValidator
{
    public function __construct(
        private readonly OperationNatureLookupResolver $lookupResolver,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return [
                'valid' => false,
                'errors' => $resolved['unresolved'],
                'payload' => $resolved['payload'],
            ];
        }

        $payload = $this->applyDefaults($resolved['payload']);
        $request = new StoreOperationNatureRequest;
        $validator = Validator::make($payload, $request->rules(), $request->messages());

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => $validator->validated(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForUpdate(array $payload): array
    {
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return [
                'valid' => false,
                'errors' => $resolved['unresolved'],
                'payload' => $resolved['payload'],
            ];
        }

        $payload = $this->applyDefaults($resolved['payload'], partial: true);
        $request = new UpdateOperationNatureRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) {
            if ($key === 'name') {
                return ['sometimes', 'required', 'string', 'max:255'];
            }

            if (is_array($rule)) {
                return array_merge(['sometimes'], $rule);
            }

            return ['sometimes', $rule];
        })->all();

        $validator = Validator::make($payload, $rules, $request->messages());

        if ($validator->fails()) {
            return [
                'valid' => false,
                'errors' => collect($validator->errors()->all())->values()->all(),
                'payload' => $payload,
            ];
        }

        return [
            'valid' => true,
            'errors' => [],
            'payload' => $validator->validated(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function previewRows(array $payload): array
    {
        $rows = [];

        foreach ([
            'name' => 'Nome',
            'pattern' => 'Padrão',
            'direction' => 'Direção',
            'cfop_internal' => 'CFOP interno',
            'cfop_interstate' => 'CFOP interestadual',
            'active' => 'Ativo',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if (is_bool($value)) {
                $value = $value ? 'Sim' : 'Não';
            }

            $rows[] = [
                'label' => $label,
                'value' => $value,
                'source' => 'usuario',
            ];
        }

        if (isset($payload['tax_group_id'])) {
            $group = TaxGroup::query()->find($payload['tax_group_id']);
            $rows[] = [
                'label' => 'Tributação',
                'value' => $group?->name ?? $payload['tax_group_id'],
                'source' => 'cadastro',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDefaults(array $payload, bool $partial = false): array
    {
        if (! $partial && ! array_key_exists('active', $payload)) {
            $payload['active'] = true;
        }

        return $payload;
    }
}
