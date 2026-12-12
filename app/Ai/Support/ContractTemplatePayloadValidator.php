<?php

namespace App\Ai\Support;

use App\Http\Requests\Fiscal\StoreContractTemplateRequest;
use App\Http\Requests\Fiscal\UpdateContractTemplateRequest;
use Illuminate\Support\Facades\Validator;

class ContractTemplatePayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $request = new StoreContractTemplateRequest;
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
        $request = new UpdateContractTemplateRequest;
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
            'type' => 'Tipo',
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

        if (isset($payload['content']) && is_string($payload['content']) && $payload['content'] !== '') {
            $rows[] = [
                'label' => 'Conteúdo',
                'value' => mb_strlen($payload['content']).' caracteres',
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
        if (! $partial && ! array_key_exists('active', $payload)) {
            $payload['active'] = true;
        }

        if (! $partial && ! array_key_exists('type', $payload)) {
            $payload['type'] = 'rental';
        }

        return $payload;
    }
}
