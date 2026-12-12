<?php

namespace App\Http\Requests\Financial;

use App\Models\FinancialTitle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSettlementRequest extends FormRequest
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
            'financial_title_id' => ['required', 'exists:financial_titles,id'],
            'financial_account_id' => ['nullable', 'exists:financial_accounts,id'],
            'payment_method_id' => ['required', 'exists:payment_methods,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'settled_at' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $titleId = $this->input('financial_title_id');
            $amount = (float) $this->input('amount', 0);

            if (! $titleId || $amount <= 0) {
                return;
            }

            $title = FinancialTitle::query()->find($titleId);

            if ($title === null) {
                return;
            }

            $remaining = max(0, (float) $title->amount - (float) $title->paid_amount);

            if ($amount > $remaining + 0.0001) {
                $validator->errors()->add(
                    'amount',
                    'O valor da baixa não pode ser maior que o saldo em aberto (R$ '.number_format($remaining, 2, ',', '.').').',
                );
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'financial_title_id.required' => 'Selecione o título a baixar.',
            'payment_method_id.required' => 'Selecione a forma de pagamento.',
            'amount.required' => 'O valor da baixa é obrigatório.',
            'settled_at.required' => 'A data da baixa é obrigatória.',
        ];
    }
}
