<?php

namespace App\Ai\Support;

use App\Http\Requests\Commercial\StorePriceTableRequest;
use Illuminate\Support\Facades\Validator;

class PriceTablePayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $request = new StorePriceTableRequest;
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
     * @return array<int, array{label: string, value: mixed, source: string}>
     */
    public function previewRows(array $payload): array
    {
        $rows = [];

        foreach ([
            'name' => 'Nome',
            'purpose' => 'Tipo',
            'valid_from' => 'Válida de',
            'valid_until' => 'Válida até',
            'is_default' => 'Padrão',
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

        if (isset($payload['items']) && is_array($payload['items'])) {
            $rows[] = [
                'label' => 'Itens',
                'value' => count($payload['items']).' produto(s)',
                'source' => 'usuario',
            ];
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDefaults(array $payload): array
    {
        $payload['purpose'] ??= 'sale';
        $payload['currency'] ??= 'BRL';
        $payload['active'] ??= true;
        $payload['is_default'] ??= false;

        return $payload;
    }
}
