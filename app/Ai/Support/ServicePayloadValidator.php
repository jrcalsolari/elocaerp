<?php

namespace App\Ai\Support;

use App\Enums\ControlMode;
use App\Http\Requests\Service\StoreServiceRequest;
use App\Models\ServiceActivity;
use Illuminate\Support\Facades\Validator;

class ServicePayloadValidator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{valid: bool, errors: array<int, string>, payload: array<string, mixed>}
     */
    public function validateForCreate(array $payload): array
    {
        $payload = $this->applyDefaults($payload);
        $request = new StoreServiceRequest;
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
        $request = new StoreServiceRequest;
        $rules = collect($request->rules())->map(function ($rule, $key) {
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
            'sku' => 'Código',
            'unit' => 'Unidade',
            'sale_price' => 'Preço de venda',
            'cost_price' => 'Preço de custo',
        ] as $key => $label) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $rows[] = [
                'label' => $label,
                'value' => $payload[$key],
                'source' => 'usuario',
            ];
        }

        if (isset($payload['service_activity_id'])) {
            $activity = ServiceActivity::query()->find($payload['service_activity_id']);
            $rows[] = [
                'label' => 'Atividade fiscal',
                'value' => $activity
                    ? trim(($activity->service_code ? $activity->service_code.' — ' : '').$activity->description)
                    : $payload['service_activity_id'],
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
            $payload['is_service'] = true;
            $payload['control_mode'] = ControlMode::Service->value;
            $payload['tracks_stock'] = false;
            $payload['status'] ??= 'active';
        } else {
            $payload['is_service'] = true;
            $payload['control_mode'] = ControlMode::Service->value;
            $payload['tracks_stock'] = false;
        }

        return $payload;
    }
}
