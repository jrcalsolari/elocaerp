<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreNcmRequest;
use App\Http\Requests\Fiscal\UpdateNcmRequest;
use App\Models\Ncm;
use Illuminate\Support\Facades\Validator;

class NcmPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->normalize($payload);
        $request = new StoreNcmRequest;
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
        $request = new UpdateNcmRequest;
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
            'code' => 'Código',
            'description' => 'Descrição',
            'start_date' => 'Início vigência',
            'end_date' => 'Fim vigência',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if ($key === 'code' && is_string($value) && strlen($value) === 8) {
                $value = Ncm::formatCode($value);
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
    private function normalize(array $payload): array
    {
        if (isset($payload['code'])) {
            $normalized = Ncm::normalizeCode((string) $payload['code']);

            if ($normalized !== null) {
                $payload['code'] = $normalized;
            }
        }

        if (isset($payload['description'])) {
            $payload['description'] = Ncm::sanitizeDescription((string) $payload['description']);
        }

        return $payload;
    }
}
