<?php

namespace App\Support\Status\Handlers;

use App\Services\Operation\ServiceOrderStatusService;
use App\Services\Status\StatusTransitionContext;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * OS: concretizar baixa as peças e gera o financeiro.
 */
class ServiceOrderStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly ServiceOrderStatusService $service) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        // QA2-COM-055: o comentário da transição é o motivo do cancelamento.
        return $this->service->transition($record, $toBase, app(StatusTransitionContext::class)->comment());
    }
}
