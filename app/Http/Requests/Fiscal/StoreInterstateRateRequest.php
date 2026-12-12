<?php

namespace App\Http\Requests\Fiscal;

use App\Models\FiscalInterstateRate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInterstateRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];

        if ($this->has('origin_state')) {
            $merge['origin_state'] = strtoupper(trim((string) $this->input('origin_state')));
        }

        if ($this->has('dest_state')) {
            $merge['dest_state'] = strtoupper(trim((string) $this->input('dest_state')));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $states = array_keys(config('locerp.brazilian_states', []));

        return [
            'origin_state' => ['required', 'string', 'size:2', Rule::in($states)],
            'dest_state' => [
                'required',
                'string',
                'size:2',
                Rule::in($states),
                'different:origin_state',
                Rule::unique(FiscalInterstateRate::class, 'dest_state')
                    ->where('origin_state', $this->input('origin_state')),
            ],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'origin_state.required' => 'A UF de origem é obrigatória.',
            'dest_state.required' => 'A UF de destino é obrigatória.',
            'dest_state.different' => 'A UF de destino deve ser diferente da origem.',
            'dest_state.unique' => 'Já existe alíquota para este par de UFs.',
            'rate_percent.required' => 'A alíquota é obrigatória.',
            'rate_percent.max' => 'A alíquota não pode ser maior que 100%.',
        ];
    }
}
