<?php

namespace App\Ai\Tools\FinancialSettlements\Concerns;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FinancialSettlement;
use Laravel\Ai\Tools\Request;

trait ResolvesFinancialSettlements
{
    use AuthorizesErpTool;

    protected function resolveFinancialSettlement(Request $request, AiAssistantContext $context): FinancialSettlement|string
    {
        if ($request->has('financial_settlement_id') && (string) $request->string('financial_settlement_id') !== '') {
            $settlement = FinancialSettlement::query()->find((string) $request->string('financial_settlement_id'));
        } else {
            $entity = $context->financialSettlementEntity();
            $contextId = $context->context['financial_settlement_id'] ?? null;

            if (is_array($entity) && ! empty($entity['id'])) {
                $settlement = FinancialSettlement::query()->find($entity['id']);
            } elseif (is_string($contextId) && $contextId !== '') {
                $settlement = FinancialSettlement::query()->find($contextId);
            } else {
                $settlement = null;
            }
        }

        if (! $settlement instanceof FinancialSettlement) {
            return $this->json(['error' => 'Baixa não encontrada. Informe financial_settlement_id ou selecione na listagem.']);
        }

        return $settlement;
    }
}
