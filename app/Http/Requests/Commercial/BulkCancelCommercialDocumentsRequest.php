<?php

namespace App\Http\Requests\Commercial;

use App\Enums\CommercialDocumentType;
use App\Http\Requests\BulkDestroyRequest;
use App\Models\CommercialDocument;
use App\Services\Cancellation\EntityCancellationService;

/**
 * Cancelamento em massa: se a seleção tem documento com efeito (locação, venda, pedido de compra, devolução de
 * venda), o motivo é obrigatório (RN-AUD-05, QA2-COM-025/054) e vale para todos os documentos selecionados.
 */
class BulkCancelCommercialDocumentsRequest extends BulkDestroyRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'reason' => [$this->selectedTypes() !== [] ? 'required' : 'nullable', 'string', 'min:3', 'max:1000'],
        ]);
    }

    /**
     * Tipos com efeito na seleção (locação, venda, pedido de compra, devolução de venda).
     *
     * @return list<string>
     */
    private function selectedTypes(): array
    {
        $ids = array_filter((array) $this->input('ids', []), 'is_string');

        if ($ids === []) {
            return [];
        }

        return CommercialDocument::query()
            ->whereIn('id', $ids)
            ->whereIn('type', array_map(
                fn (CommercialDocumentType $type) => $type->value,
                EntityCancellationService::BULK_REASON_DOCUMENT_TYPES,
            ))
            ->distinct()
            ->pluck('type')
            ->map(fn ($type) => $type instanceof CommercialDocumentType ? $type->value : (string) $type)
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => $this->selectedTypes() === [CommercialDocumentType::Rental->value]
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
