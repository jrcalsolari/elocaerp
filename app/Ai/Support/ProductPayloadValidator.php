<?php

namespace App\Ai\Support;

use App\Http\Requests\Product\StoreProductRequest;
use Illuminate\Support\Facades\Validator;

class ProductPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $request = new StoreProductRequest;
        $validator = Validator::make($payload, $request->baseRules(), $request->messages());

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
        $payload = $this->applyDefaults($payload, partial: true);
        $request = new StoreProductRequest;
        $rules = collect($request->baseRules())->map(function ($rule, $key) {
            if ($key === 'name') {
                return ['sometimes', 'required', 'string', 'max:255'];
            }

            if ($key === 'control_mode') {
                return ['sometimes', ...array_filter((array) $rule, fn ($r) => $r !== 'required')];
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
            'sku' => 'SKU',
            'control_mode' => 'Modo de controle',
            'unit' => 'Unidade',
            'sale_price' => 'Preço de venda',
            'cost_price' => 'Preço de custo',
            'sale_enabled' => 'Venda',
            'rental_enabled' => 'Locação',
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

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDefaults(array $payload, bool $partial = false): array
    {
        if (! $partial) {
            $payload['is_service'] ??= false;
            $payload['control_mode'] ??= 'quantity_tracked';
            $payload['status'] ??= 'active';
        }

        $payload['sale_enabled'] ??= true;
        $payload['rental_enabled'] ??= false;
        $payload['pdv_enabled'] ??= false;
        $payload['tracks_stock'] ??= in_array($payload['control_mode'] ?? '', ['serialized', 'quantity_tracked'], true);

        return $payload;
    }
}
