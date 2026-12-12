<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreServiceActivityRequest;
use Illuminate\Support\Facades\Validator;

class ServiceActivityPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $request = new StoreServiceActivityRequest;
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
        $payload = $this->applyDefaults($payload, partial: true);
        $request = new StoreServiceActivityRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) {
            if ($key === 'description') {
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
            'service_code' => 'Código LC 116',
            'description' => 'Descrição',
            'iss_rate' => 'ISS %',
            'iss_exigibility' => 'Exigibilidade ISS',
            'nbs_code' => 'NBS',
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

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function applyDefaults(array $payload, bool $partial = false): array
    {
        if (! $partial) {
            $payload['active'] ??= true;
            $payload['iss_exigibility'] ??= '1';
        }

        foreach (['service_code', 'nbs_code'] as $key) {
            if (array_key_exists($key, $payload) && $payload[$key] === '') {
                $payload[$key] = null;
            }
        }

        return $payload;
    }
}
