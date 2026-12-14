<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Models\CommercialDocument;
use App\Services\Cancellation\EntityCancellationService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RN-AUD-05 (QA2-COM-025/055): cancelar documento com efeito (locação, venda, pedido de compra, devolução de
 * venda, O.S.) exige motivo. Orçamento, proposta, negociação e cotação aceitam motivo opcional.
 */
class CancelCommercialDocumentRequest extends FormRequest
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
        $document = $this->route('commercialDocument');
        $requiresReason = $document instanceof CommercialDocument
            && app(EntityCancellationService::class)->requiresReason($document);

        return [
            'reason' => [$requiresReason ? 'required' : 'nullable', 'string', 'min:3', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => $this->route('commercialDocument')?->type === CommercialDocumentType::Rental
                ? 'Informe o motivo do cancelamento da locação.'
                : 'Informe o motivo do cancelamento.',
            'reason.min' => 'Descreva o motivo do cancelamento com pelo menos 3 caracteres.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['reason' => 'motivo do cancelamento'];
    }
}
