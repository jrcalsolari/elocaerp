<?php

namespace App\Http\Requests\Onboarding;

use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOnboardingBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $payload = $this->all();

        if (isset($payload['address']) && is_array($payload['address'])) {
            $payload['address'] = BrazilianInputNormalizer::normalizeAddress($payload['address']);
        }

        $this->merge($payload);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'business_regime' => ['required', 'string', Rule::in(['simples_nacional', 'lucro_presumido', 'lucro_real'])],
            'state_registration_exempt' => ['boolean'],
            'state_registration' => ['nullable', 'string', 'max:30', 'required_if:state_registration_exempt,false'],
            'address' => ['nullable', 'array'],
            'address.zip_code' => ['nullable', 'string', 'max:9'],
            'address.street' => ['nullable', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:20'],
            'address.complement' => ['nullable', 'string', 'max:255'],
            'address.neighborhood' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:255'],
            'address.state' => ['nullable', 'string', 'size:2'],
            'address.ibge_code' => ['nullable', 'string', 'max:7'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da filial.',
            'business_regime.required' => 'Selecione o regime tributário.',
            'state_registration.required_if' => 'Informe a inscrição estadual ou marque isento.',
        ];
    }
}
