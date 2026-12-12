<?php

namespace App\Ai\Catalog;

use App\Enums\EntityType;
use App\Enums\FormRequiredScope;

final class FormRequiredFieldAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'form_required_fields',
            'entity_types' => collect(EntityType::cases())
                ->map(fn (EntityType $type) => ['value' => $type->value, 'label' => $type->label()])
                ->values()
                ->all(),
            'partner_scopes' => FormRequiredScope::partnerOptions(),
            'financial_title_scopes' => FormRequiredScope::financialTitleOptions(),
            'commercial_document_scopes' => FormRequiredScope::commercialDocumentOptions(),
            'modelo' => [
                'descricao' => 'Campos obrigatórios por módulo e escopo. lock=none são configuráveis.',
                'campos' => [
                    'entity_type' => 'Módulo atual da tela',
                    'scope' => 'Escopo (parceiro, receivable, quotation…)',
                    'field_key' => 'Chave do campo no catálogo',
                    'required' => 'true=obrigatório, false=opcional (somente lock=none)',
                ],
            ],
            'tools' => [
                'get_form_required_fields' => 'Catálogo de campos do entity_type+scope',
                'set_form_required_field' => 'Altera um campo por vez (confirmação UI)',
            ],
            'regras' => [
                'lock' => 'Campos com lock !== none não podem ser alterados',
            ],
        ];
    }
}
