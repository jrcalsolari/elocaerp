<?php

namespace App\Ai\Tools\FinancialSettlements;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialSettlements\Concerns\ResolvesFinancialSettlements;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetSettlementTool implements Tool
{
    use ResolvesFinancialSettlements;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Detalhe de uma baixa (título, valor, conta, estorno).';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.settlements.view')) {
            return $error;
        }

        $resolved = $this->resolveFinancialSettlement($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        $resolved->load(['title.partner', 'financialAccount', 'paymentMethod', 'reversal']);

        return $this->json([
            'settlement' => [
                'id' => $resolved->id,
                'amount' => (float) $resolved->amount,
                'settled_at' => $resolved->settled_at?->format('Y-m-d'),
                'notes' => $resolved->notes,
                'financial_account' => $resolved->financialAccount?->name,
                'payment_method' => $resolved->paymentMethod?->name,
                'title' => $resolved->title ? [
                    'id' => $resolved->title->id,
                    'description' => $resolved->title->description,
                    'type' => $resolved->title->type->value,
                    'partner_name' => $resolved->title->partner?->name,
                ] : null,
                'reversed' => $resolved->reversal !== null,
                'reversal_reason' => $resolved->reversal?->reason,
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_settlement_id' => $schema->string()->description('UUID da baixa'),
        ];
    }
}
