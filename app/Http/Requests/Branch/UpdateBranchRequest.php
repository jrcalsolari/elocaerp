<?php

namespace App\Http\Requests\Branch;

use App\Enums\TaxRegime;
use App\Models\Branch;
use App\Rules\UniqueBranchDocument;
use App\Support\Brazilian\BrazilianInputNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBranchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(BrazilianInputNormalizer::normalizeBranchPayload($this->all()));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Branch|null $branch */
        $branch = $this->route('branch');

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', new UniqueBranchDocument($branch?->id)],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_main' => ['boolean'],
            'active' => ['boolean'],
            'address' => ['nullable', 'array'],
            'address.zip_code' => ['nullable', 'string', 'max:9'],
            'address.street' => ['nullable', 'string', 'max:255'],
            'address.number' => ['nullable', 'string', 'max:20'],
            'address.complement' => ['nullable', 'string', 'max:255'],
            'address.neighborhood' => ['nullable', 'string', 'max:255'],
            'address.city' => ['nullable', 'string', 'max:255'],
            'address.state' => ['nullable', 'string', 'size:2'],
            'address.ibge_code' => ['nullable', 'string', 'max:7'],
            'crt' => ['nullable', 'integer', 'in:1,2,3,4'],
            'tax_regime' => ['nullable', 'string', Rule::enum(TaxRegime::class)],
            'state_registration' => ['nullable', 'string', 'max:30'],
            'municipal_registration' => ['nullable', 'string', 'max:30'],
            'cnae' => ['nullable', 'string', 'max:10'],
            'ibge_code' => ['nullable', 'string', 'max:7'],
            'fiscal_environment' => ['nullable', 'string', 'in:production,homologation'],
            'csc' => ['nullable', 'string', 'max:100'],
            'csc_id' => ['nullable', 'string', 'max:10'],
            'nfce_emission_enabled' => ['boolean'],
            'inf_resp_tec' => ['nullable', 'array'],
            'inf_resp_tec.CNPJ' => ['nullable', 'string', 'max:20'],
            'inf_resp_tec.xContato' => ['nullable', 'string', 'max:255'],
            'inf_resp_tec.email' => ['nullable', 'email', 'max:255'],
            'inf_resp_tec.fone' => ['nullable', 'string', 'max:20'],
            'rental_iss_policy' => ['nullable', 'string', 'max:30'],
            'rental_pis_mode' => ['nullable', 'string', 'in:cumulative,non_cumulative'],
            'settings' => ['nullable', 'array'],
            'settings.p_tot_trib_fed' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.p_tot_trib_est' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'settings.p_tot_trib_mun' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rental_billing_mode' => ['nullable', 'string', 'in:invoice_and_nfse,invoice_only,nfse_only'],
            'simples_hybrid' => ['boolean'],
            'simples_factor_r' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'attendance' => ['nullable', 'array'],
            'attendance.timezone' => ['nullable', 'string', 'max:64'],
            'attendance.attendance_24x7' => ['boolean'],
            'attendance.windows' => ['nullable', 'array'],
            'attendance.windows.*.weekday' => ['integer', 'between:0,6'],
            'attendance.windows.*.start_time' => ['nullable', 'date_format:H:i'],
            'attendance.windows.*.end_time' => ['nullable', 'date_format:H:i'],
            'attendance.windows.*.active' => ['boolean'],
            'attendance.holidays' => ['nullable', 'array'],
            'attendance.holidays.*.date' => ['nullable', 'date'],
            'attendance.holidays.*.name' => ['nullable', 'string', 'max:255'],
            'attendance.holidays.*.recurring' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'O nome da filial é obrigatório.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'address.zip_code' => 'CEP',
            'address.street' => 'logradouro',
            'address.number' => 'número',
            'address.complement' => 'complemento',
            'address.neighborhood' => 'bairro',
            'address.city' => 'cidade',
            'address.state' => 'UF',
            'address.ibge_code' => 'código IBGE do município',
            'tax_regime' => 'regime tributário',
            'crt' => 'CRT',
        ];
    }
}
