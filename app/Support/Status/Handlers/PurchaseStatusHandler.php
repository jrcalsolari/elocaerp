<?php

namespace App\Support\Status\Handlers;

use App\Services\Operation\PurchaseStatusService;
use App\Services\Status\StatusTransitionContext;
use App\Support\Status\StatusBaseHandler;
use Illuminate\Database\Eloquent\Model;

/**
 * Compra: confirmar dá entrada no estoque e gera contas a pagar; cancelar estorna o estoque.
 */
class PurchaseStatusHandler implements StatusBaseHandler
{
    public function __construct(private readonly PurchaseStatusService $service) {}

    public function changeBase(Model $record, string $toBase): Model
    {
        // QA2-COM-055: o comentário da transição é o motivo do cancelamento.
        return $this->service->transition($record, $toBase, app(StatusTransitionContext::class)->comment());
    }
}
