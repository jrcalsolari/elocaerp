<?php

namespace App\Support\Status\Modules;

use App\Enums\EntityType;
use App\Enums\StatusCapability as Cap;
use App\Enums\StatusCategory as Cat;
use App\Support\Status\BaseState;

class FiscalDocumentStatusModule extends TableBackedStatusModule
{
    public function entityType(): EntityType
    {
        return EntityType::FiscalDocument;
    }

    public function group(): string
    {
        return self::GROUP_FINANCIAL;
    }

    protected function table(): string
    {
        return 'fiscal_documents';
    }

    public function workflowEditable(): bool
    {
        return false;
    }

    public function allowsCustomSituations(): bool
    {
        return false;
    }

    protected function defineBaseStates(): array
    {
        return [
            BaseState::make('draft', 'Rascunho', Cat::Todo, initial: true, color: 'gray'),
            BaseState::make('pending', 'Pendente', Cat::InProgress, color: 'amber'),
            BaseState::make('issued', 'Emitida', Cat::InProgress, color: 'blue'),
            BaseState::make('authorized', 'Autorizado', Cat::Done, [Cap::IssuesFiscal], color: 'green'),
            BaseState::make('rejected', 'Rejeitado', Cat::InProgress, color: 'red', description: 'Rejeitado pela SEFAZ; pode ser corrigido e retransmitido.'),
            BaseState::make('cancelled', 'Cancelado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
            BaseState::make('inutilized', 'Inutilizado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
            BaseState::make('denied', 'Denegado', Cat::Cancelled, [Cap::LocksEditing, Cap::Terminal], [], color: 'red'),
            BaseState::make('imported', 'Importado', Cat::Done, color: 'blue'),
        ];
    }
}
