<?php

namespace App\Http\Requests\Financial;

use Illuminate\Foundation\Http\FormRequest;

class BulkSettleFinancialTitlesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'financial_account_id' => $this->financial_account_id ?: null,
            'payment_method_id' => $this->payment_method_id ?: null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['uuid', 'exists:financial_titles,id'],
            'financial_account_id' => ['nullable', 'exists:financial_accounts,id'],
            'payment_method_id' => ['required', 'exists:payment_methods,id'],
            'settled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment_method_id.required' => 'Selecione a forma de pagamento.',
        ];
    }
}
