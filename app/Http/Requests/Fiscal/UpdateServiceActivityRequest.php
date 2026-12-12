<?php

namespace App\Http\Requests\Fiscal;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'service_code' => $this->blankToNull('service_code'),
            'nbs_code' => $this->blankToNull('nbs_code'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_code' => [
                'nullable',
                'string',
                'max:20',
                Rule::unique('service_activities', 'service_code')->ignore($this->route('serviceActivity')),
            ],
            'description' => ['sometimes', 'required', 'string', 'max:255'],
            'iss_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'iss_exigibility' => ['nullable', 'string', 'in:1,2,3,4,5,6,7'],
            'tp_imunidade' => ['nullable', 'string', 'max:2'],
            'n_processo' => ['nullable', 'string', 'max:30'],
            'incidence_ibge' => ['nullable', 'string', 'max:7'],
            'taxation_code' => ['nullable', 'string', 'max:20'],
            'nbs_code' => [
                'nullable',
                'string',
                'regex:/^\d{9}$/',
                Rule::exists('central.fiscal_nbs', 'code'),
                Rule::unique('service_activities', 'nbs_code')->ignore($this->route('serviceActivity')),
            ],
            'pis_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cofins_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'csll_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'ir_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'inss_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'active' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'description.required' => 'A descrição da atividade é obrigatória.',
            'nbs_code.regex' => 'O código NBS deve ter 9 dígitos.',
            'nbs_code.exists' => 'Selecione um código NBS válido do catálogo oficial.',
        ];
    }

    private function blankToNull(string $key): ?string
    {
        $value = $this->input($key);

        return $value === '' || $value === null ? null : $value;
    }
}
