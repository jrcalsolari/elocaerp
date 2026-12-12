<?php

namespace App\Http\Requests\Partner;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Enums\PartnerType;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Http\Requests\Partner\Concerns\NormalizesPartnerInput;
use App\Http\Requests\Partner\Concerns\NormalizesPartnerName;
use App\Http\Requests\Partner\Concerns\ResolvesPartnerTypeForValidation;
use App\Http\Requests\Partner\Concerns\ValidatesPartnerPrimaryCollections;
use App\Rules\BrazilianDocument;
use App\Rules\UniquePartnerDocument;
use App\Rules\UniquePartnerForeignDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePartnerRequest extends FormRequest
{
    use MergesTenantRequiredFields;
    use NormalizesPartnerInput;
    use NormalizesPartnerName;
    use ResolvesPartnerTypeForValidation;
    use ValidatesPartnerPrimaryCollections;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizePartnerInput();
        $this->normalizePartnerName();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->mergeTenantRequiredFields(
            $this->baseRules(),
            EntityType::Partner,
            FormRequiredScope::Generic,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function baseRules(): array
    {
        return [
            'type' => ['required', Rule::enum(PartnerType::class)],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'trade_name' => ['nullable', 'string', 'max:255'],
            'document' => ['nullable', 'string', 'max:20', new UniquePartnerDocument, new BrazilianDocument],
            'foreign_document' => ['nullable', 'string', 'max:50', new UniquePartnerForeignDocument],
            'state_registration' => ['nullable', 'string', 'max:20'],
            'municipal_registration' => ['nullable', 'string', 'max:20'],
            'identity_document' => ['nullable', 'string', 'max:20'],
            'birth_date' => ['nullable', 'date', 'before_or_equal:today', Rule::prohibitedIf(fn () => $this->birthDateProhibitedUnlessPf())],
            'icms_taxpayer_type' => ['nullable', 'string', 'max:30'],
            'ind_ie_dest' => ['nullable', 'integer', 'in:1,2,9'],
            'ind_final' => ['boolean'],
            'withholds_iss' => ['boolean'],
            'is_simples_nacional' => ['boolean'],
            'is_ibscbs_taxpayer' => ['boolean'],
            'suframa' => ['nullable', 'string', 'max:20'],
            'legal_nature_code' => ['nullable', 'string', 'max:10'],
            'legal_nature_label' => ['nullable', 'string', 'max:255'],
            'tp_ente_gov' => ['nullable', 'integer', 'in:1,2,3,4'],
            'is_public_law' => ['boolean'],
            'is_public_company' => ['boolean'],
            'nif' => ['nullable', 'string', 'max:30'],
            'c_nao_nif' => ['nullable', 'string', 'max:5'],
            'website' => ['nullable', 'string', 'max:255'],
            'phone_2' => ['nullable', 'string', 'max:20'],
            'allow_credit_exceed' => ['boolean'],
            'internal_notes' => ['nullable', 'string'],
            'public_notes' => ['nullable', 'string'],
            'commercial_responsible_id' => ['nullable', 'uuid'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'whatsapp' => ['nullable', 'string', 'max:20'],
            'whatsapp_country_code' => ['nullable', 'string', 'max:5'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'is_lead' => ['boolean'],
            'is_client' => ['boolean'],
            'is_supplier' => ['boolean'],
            'is_carrier' => ['boolean'],
            'is_representative' => ['boolean'],
            'is_employee' => ['boolean'],
            'partner_origin_id' => ['nullable', 'uuid', 'exists:partner_origins,id'],
            'partner_classification_id' => ['nullable', 'uuid', 'exists:partner_classifications,id'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', 'max:50'],
            'contacts' => ['nullable', 'array'],
            'contacts.*.name' => ['required_with:contacts', 'string', 'max:255'],
            'contacts.*.role' => ['nullable', 'string', 'max:100'],
            'contacts.*.email' => ['nullable', 'email', 'max:255'],
            'contacts.*.phone' => ['nullable', 'string', 'max:20'],
            'contacts.*.whatsapp' => ['nullable', 'string', 'max:20'],
            'contacts.*.whatsapp_country_code' => ['nullable', 'string', 'max:5'],
            'contacts.*.is_primary' => ['boolean'],
            'addresses' => ['nullable', 'array'],
            'addresses.*.type' => ['nullable', 'string', 'max:20'],
            'addresses.*.zip_code' => ['nullable', 'string', 'max:10'],
            'addresses.*.street' => ['nullable', 'string', 'max:255'],
            'addresses.*.number' => ['nullable', 'string', 'max:20'],
            'addresses.*.complement' => ['nullable', 'string', 'max:255'],
            'addresses.*.neighborhood' => ['nullable', 'string', 'max:100'],
            'addresses.*.city' => ['nullable', 'string', 'max:100'],
            'addresses.*.state' => ['nullable', 'string', 'size:2'],
            'addresses.*.ibge_code' => ['nullable', 'string', 'max:7'],
            'addresses.*.country' => ['nullable', 'string', 'size:2'],
            'addresses.*.is_primary' => ['boolean'],
            'bank_accounts' => ['nullable', 'array'],
            'bank_accounts.*.bank_code' => ['nullable', 'string', 'max:10'],
            'bank_accounts.*.bank_name' => ['nullable', 'string', 'max:100'],
            'bank_accounts.*.agency' => ['nullable', 'string', 'max:20'],
            'bank_accounts.*.account_number' => ['nullable', 'string', 'max:30'],
            'bank_accounts.*.account_type' => ['nullable', 'string', 'max:20'],
            'bank_accounts.*.pix_key' => ['nullable', 'string', 'max:100'],
            'bank_accounts.*.is_primary' => ['boolean'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'O tipo de parceiro é obrigatório.',
            'name.required' => 'Informe o nome ou a razão social.',
            'legal_name.required' => 'Informe o nome ou a razão social.',
            'name.max' => 'O nome não pode ter mais de :max caracteres.',
            'email.email' => 'Informe um e-mail válido.',
            'credit_limit.numeric' => 'O limite de crédito deve ser numérico.',
            'credit_limit.min' => 'O limite de crédito não pode ser negativo.',
            'contacts.*.name.required_with' => 'Informe o nome do contato.',
            'contacts.*.email.email' => 'Informe um e-mail válido para o contato.',
            'addresses.*.state.size' => 'Informe a UF com 2 caracteres.',
            'bank_accounts.*.bank_code.max' => 'Código do banco inválido.',
        ];
    }
}
