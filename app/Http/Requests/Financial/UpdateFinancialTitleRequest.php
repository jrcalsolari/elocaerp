<?php

namespace App\Http\Requests\Financial;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Http\Requests\Concerns\MergesTenantRequiredFields;
use App\Models\FinancialTitle;
use Illuminate\Foundation\Http\FormRequest;

class UpdateFinancialTitleRequest extends FormRequest
{
    use MergesTenantRequiredFields;

    public function authorize(): bool
    {
        return true;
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
        /** @var FinancialTitle $title */
        $title = $this->route('financialTitle');

        return $this->mergeTenantRequiredFields(
            $this->baseRules(),
            EntityType::FinancialTitle,
            FormRequiredScope::forFinancialTitleType($title->type),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function baseRules(): array
    {
        return [
            'partner_id' => ['nullable', 'exists:partners,id'],
            'commercial_document_id' => ['nullable', 'exists:commercial_documents,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
            'chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
            'withholding_amount' => ['nullable', 'numeric', 'min:0'],
            'interest_amount' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'due_date' => ['required', 'date'],
            'issue_date' => ['nullable', 'date'],
            'competence_date' => ['nullable', 'date'],
            'custom_fields' => ['nullable', 'array'],
        ];
    }
}
