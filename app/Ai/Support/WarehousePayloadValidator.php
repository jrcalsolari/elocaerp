<?php

namespace App\Ai\Support;

use App\Http\Requests\Settings\StoreWarehouseRequest;
use App\Http\Requests\Settings\UpdateWarehouseRequest;
use App\Models\Branch;
use App\Models\FieldTechnician;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class WarehousePayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);

        $request = new StoreWarehouseRequest;
        $validator = Validator::make($payload, $request->rules(), $request->messages());
        $request->withFieldBackpackWarehouseValidator($validator);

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
    public function validateForUpdate(Warehouse $warehouse, array $payload): array
    {
        $payload = $this->applyDefaults($payload, partial: true);

        $request = new UpdateWarehouseRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) use ($warehouse) {
            if ($key === 'code') {
                return ['sometimes', 'required', 'string', 'max:20', Rule::unique('warehouses', 'code')->ignore($warehouse->id)];
            }

            if ($key === 'name') {
                return ['sometimes', 'required', 'string', 'max:255'];
            }

            if (is_array($rule)) {
                return array_merge(['sometimes'], $rule);
            }

            return ['sometimes', $rule];
        })->all();

        $validator = Validator::make($payload, $rules, $request->messages());
        $request->withFieldBackpackWarehouseValidator($validator, $warehouse);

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
            'name' => 'Nome',
            'branch_id' => 'Filial (ID)',
            'is_field_backpack' => 'Mochila de campo',
            'field_technician_id' => 'Colaborador (ID)',
            'active' => 'Ativo',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if ($key === 'branch_id' && is_string($value)) {
                $branch = Branch::query()->find($value);
                $value = $branch?->name ?? $value;
                $label = 'Filial';
            }

            if ($key === 'field_technician_id' && is_string($value)) {
                $technician = FieldTechnician::query()
                    ->with('partner:id,name')
                    ->find($value);
                $value = $technician?->partner?->name ?? $value;
                $label = 'Colaborador';
            }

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
            $payload['is_field_backpack'] ??= false;
        }

        if (array_key_exists('is_field_backpack', $payload) && ! $payload['is_field_backpack']) {
            $payload['field_technician_id'] = null;
        }

        return $payload;
    }
}
