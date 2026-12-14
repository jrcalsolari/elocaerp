<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Conversão de documento: orçamento vira venda/locação com ajustes opcionais; os demais tipos pedem o tipo de destino.
 */
class ConvertCommercialDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        if ($this->isQuotation()) {
            return [
                'warehouse_id' => ['nullable', 'exists:warehouses,id'],
                'payment_method' => ['nullable', 'string', 'max:100'],
                'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
                'payment_terms' => ['nullable', 'string', 'max:30'],
                'installments_count' => ['nullable', 'integer', 'min:1', 'max:120'],
                'start_date' => ['nullable', 'date'],
                'end_date' => ['nullable', 'date'],
                'billing_next_due_date' => ['nullable', 'date'],
                'invoice_generate_days_before' => ['nullable', 'integer', 'min:0'],
                'billing_frequency' => ['nullable', 'string', 'max:30'],
                'billing_repeat_mode' => ['nullable', 'string', 'max:30'],
                'billing_repeat_until' => ['nullable', 'date'],
                'billing_repeat_count' => ['nullable', 'integer', 'min:1'],
                'billing_email_mode' => ['nullable', 'string', 'max:30'],
                'generate_first_invoice' => ['nullable', 'boolean'],
                'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
                'chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            ];
        }

        return [
            'target_type' => ['required', 'string', Rule::enum(CommercialDocumentType::class)],
            'supplier_id' => ['nullable', 'exists:partners,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'depósito',
            'payment_method_id' => 'forma de pagamento',
            'installments_count' => 'parcelas',
            'start_date' => 'início da locação',
            'end_date' => 'fim da locação',
            'billing_next_due_date' => 'próximo vencimento',
            'cost_center_id' => 'centro de custo',
            'chart_of_account_id' => 'plano de contas',
            'target_type' => 'tipo de destino',
            'supplier_id' => 'fornecedor',
        ];
    }

    private function isQuotation(): bool
    {
        $document = $this->route('commercialDocument');

        return $document instanceof CommercialDocument && $document->type === CommercialDocumentType::Quotation;
    }
}
