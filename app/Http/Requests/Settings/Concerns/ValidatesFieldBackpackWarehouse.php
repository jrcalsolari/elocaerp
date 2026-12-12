<?php

namespace App\Http\Requests\Settings\Concerns;

use App\Models\Warehouse;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesFieldBackpackWarehouse
{
    protected function prepareFieldBackpackWarehouse(): void
    {
        if (! $this->boolean('is_field_backpack')) {
            $this->merge([
                'is_field_backpack' => false,
                'field_technician_id' => null,
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function fieldBackpackWarehouseRules(?string $ignoreWarehouseId = null): array
    {
        return [
            'is_field_backpack' => ['sometimes', 'boolean'],
            'field_technician_id' => [
                'nullable',
                'uuid',
                Rule::exists('field_technicians', 'id')->where(fn ($query) => $query->whereNull('archived_at')),
            ],
        ];
    }

    public function withFieldBackpackWarehouseValidator(Validator $validator, ?Warehouse $existing = null): void
    {
        $validator->after(function (Validator $validator) use ($existing): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $data = $validator->getData();
            $hasIsBackpackKey = array_key_exists('is_field_backpack', $data);
            $hasTechnicianKey = array_key_exists('field_technician_id', $data);

            if ($existing !== null && ! $hasIsBackpackKey && ! $hasTechnicianKey) {
                return;
            }

            $isBackpack = $hasIsBackpackKey
                ? filter_var($data['is_field_backpack'], FILTER_VALIDATE_BOOLEAN)
                : (bool) $existing?->is_field_backpack;

            $technicianId = $data['field_technician_id'] ?? null;

            if ($isBackpack) {
                if (! filled($technicianId)) {
                    $validator->errors()->add(
                        'field_technician_id',
                        'Selecione o colaborador dono da mochila.',
                    );

                    return;
                }

                if ($existing !== null
                    && $existing->is_field_backpack
                    && filled($existing->field_technician_id)
                    && $technicianId !== $existing->field_technician_id) {
                    $validator->errors()->add(
                        'field_technician_id',
                        'Não é permitido alterar o colaborador de uma mochila existente. Crie outro depósito ou transfira o estoque manualmente.',
                    );

                    return;
                }

                $duplicate = Warehouse::query()
                    ->where('is_field_backpack', true)
                    ->where('field_technician_id', $technicianId);

                if ($existing !== null) {
                    $duplicate->where('id', '!=', $existing->id);
                }

                if ($duplicate->exists()) {
                    $validator->errors()->add(
                        'field_technician_id',
                        'Este colaborador já possui um depósito mochila cadastrado.',
                    );
                }

                return;
            }

            if (filled($technicianId)) {
                $validator->errors()->add(
                    'field_technician_id',
                    'O colaborador só pode ser informado quando o depósito for mochila de campo.',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function fieldBackpackWarehouseAttributes(): array
    {
        return [
            'is_field_backpack' => 'depósito mochila',
            'field_technician_id' => 'colaborador',
        ];
    }
}
