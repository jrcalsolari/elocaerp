<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreInterstateRateRequest;
use App\Http\Requests\Fiscal\UpdateInterstateRateRequest;
use Illuminate\Support\Facades\Validator;

class FiscalInterstateRatePayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->normalize($payload);
        $request = new StoreInterstateRateRequest;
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
        $payload = $this->normalize($payload);
        $request = new UpdateInterstateRateRequest;
        $rules = collect($request->rules())->map(function ($rule) {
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
            'origin_state' => 'UF origem',
            'dest_state' => 'UF destino',
            'rate_percent' => 'Alíquota (%)',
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

        $rows[] = [
            'label' => 'Escopo',
            'value' => 'Catálogo central (compartilhado entre tenants)',
            'source' => 'sistema',
        ];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalize(array $payload): array
    {
        foreach (['origin_state', 'dest_state'] as $field) {
            if (isset($payload[$field])) {
                $payload[$field] = strtoupper(trim((string) $payload[$field]));
            }
        }

        if (! array_key_exists('active', $payload)) {
            $payload['active'] = true;
        }

        return $payload;
    }
}
