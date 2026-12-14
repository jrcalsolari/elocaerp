<?php

namespace App\Support\Status\Handlers;

use App\Services\Commercial\CommercialDocumentStatusService;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Venda, orçamento e documentos comerciais genéricos: aprovação gera NF-e automática e lançamento.
 */
class CommercialDocumentStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly CommercialDocumentStatusService $service) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        return $this->service->transition($record, $toBase);
    }
}
