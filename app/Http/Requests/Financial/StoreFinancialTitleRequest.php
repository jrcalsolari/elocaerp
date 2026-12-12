<?php

namespace App\Http\Requests\Financial;

use App\Enums\EntityType;
use App\Enums\FinancialTitleType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Models\FinancialTitle;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFinancialTitleRequest extends FormRequest
{
    use MergesTenantRequiredFields;

    public function authorize(): bool
    {
        $type = FinancialTitleType::tryFrom((string) $this->input('type'));

        if ($type === null || $this->user() === null) {
            return true;
        }

        return FinancialTitlePermissions::allows($this->user(), 'create', $type);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'partner_id' => $this->partner_id ?: null,
            'commercial_document_id' => $this->commercial_document_id ?: null,
            'cost_center_id' => $this->cost_center_id ?: null,
            'chart_of_account_id' => $this->chart_of_account_id ?: null,
            'payment_method_id' => $this->payment_method_id ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = FinancialTitleType::tryFrom((string) $this->input('type'));

        $rules = $this->mergeTenantRequiredFields(
            $this->baseRules(),
            EntityType::FinancialTitle,
            $type instanceof FinancialTitleType
                ? FormRequiredScope::forFinancialTitleType($type)
                : FormRequiredScope::Generic,
        );

        if ($this->duplicateSourceAllowsOptionalPartner()) {
            $rules['partner_id'] = ['nullable', 'exists:partners,id'];
        }

        return $rules;
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseRules(): array
    {
        return [
            'type' => ['required', Rule::enum(FinancialTitleType::class)],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'commercial_document_id' => ['nullable', 'exists:commercial_documents,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
            'withholding_amount' => ['nullable', 'numeric', 'min:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['required', 'date'],
            'issue_date' => ['nullable', 'date'],
            'competence_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'settle_now' => ['sometimes', 'boolean'],
            'financial_account_id' => ['nullable', 'exists:financial_accounts,id'],
            'settled_at' => ['nullable', 'date'],
            'custom_fields' => ['nullable', 'array'],
            'duplicate_source_id' => ['nullable', 'uuid', 'exists:financial_titles,id'],
        ];
    }

    private function duplicateSourceAllowsOptionalPartner(): bool
    {
        $sourceId = $this->input('duplicate_source_id');

        if (! $sourceId) {
            return false;
        }

        $source = FinancialTitle::query()->find($sourceId);

        return $source !== null && ! $source->partner_id;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Informe o valor do título.',
            'due_date.required' => 'Informe a data de vencimento.',
        ];
    }
}
