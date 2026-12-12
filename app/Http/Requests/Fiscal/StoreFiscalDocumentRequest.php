<?php

namespace App\Http\Requests\Fiscal;

use App\Enums\FiscalDocumentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFiscalDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'commercial_document_id' => $this->commercial_document_id ?: null,
            'partner_id' => $this->partner_id ?: null,
            'branch_id' => $this->branch_id ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(FiscalDocumentType::class)],
            'commercial_document_id' => ['nullable', 'exists:commercial_documents,id'],
            'partner_id' => ['nullable', 'exists:partners,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'financial_title_id' => ['nullable', 'exists:financial_titles,id'],
            'issue_date' => ['nullable', 'date'],
            'subtotal' => ['nullable', 'numeric', 'min:0'],
            'tax_total' => ['nullable', 'numeric', 'min:0'],
            'total' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'O tipo de documento fiscal é obrigatório.',
            'total.required' => 'O valor total é obrigatório.',
        ];
    }
}
