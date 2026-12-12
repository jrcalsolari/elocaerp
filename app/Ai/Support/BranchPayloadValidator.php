<?php

namespace App\Ai\Support;

use App\Http\Requests\Branch\StoreBranchRequest;
use App\Http\Requests\Branch\UpdateBranchRequest;
use App\Models\Branch;
use App\Rules\UniqueBranchDocument;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Support\Facades\Validator;

class BranchPayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $payload = BrazilianInputNormalizer::normalizeBranchPayload($payload);

        $request = new StoreBranchRequest;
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
    public function validateForUpdate(Branch $branch, array $payload): array
    {
        $payload = $this->applyDefaults($payload, partial: true);
        $payload = BrazilianInputNormalizer::normalizeBranchPayload($payload);

        $request = new UpdateBranchRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) use ($branch) {
            if ($key === 'name') {
                return ['sometimes', 'required', 'string', 'max:255'];
            }

            if ($key === 'document') {
                return ['nullable', 'string', 'max:20', new UniqueBranchDocument($branch->id)];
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
            'name' => 'Razão social',
            'trade_name' => 'Nome fantasia',
            'document' => 'CNPJ',
            'email' => 'E-mail',
            'phone' => 'Telefone',
            'is_main' => 'Matriz',
            'active' => 'Ativa',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if (is_bool($value)) {
                $value = $value ? 'Sim' : 'Não';
            }

            if ($key === 'address' && is_array($value)) {
                $parts = array_filter([
                    $value['street'] ?? null,
                    $value['number'] ?? null,
                    $value['city'] ?? null,
                    $value['state'] ?? null,
                ]);
                $value = $parts !== [] ? implode(', ', $parts) : '—';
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
        }

        return $payload;
    }
}
