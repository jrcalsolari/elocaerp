<?php

namespace App\Support\Status\Handlers;

use App\Enums\TicketStatus;
use App\Services\Operation\TicketService;
use App\Services\Status\StatusTransitionContext;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Chamado: mantém marcos (primeira resposta, resolução, reabertura) e ocorrências.
 */
class TicketStatusHandler implements StatusBaseHandler
{
    public function __construct(
        private readonly TicketService $service,
        private readonly StatusTransitionContext $context,
    ) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        return $this->service->transition($record, TicketStatus::from($toBase), $this->context->userId());
    }
}
