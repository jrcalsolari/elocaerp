<?php

namespace App\Ai\Tools\FinancialSettlements;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialSettlements\Concerns\ResolvesFinancialSettlements;
use App\Http\Requests\Financial\ReverseSettlementRequest;
use App\Services\Financial\SettlementService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class ReverseFinancialSettlementTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use ResolvesFinancialSettlements;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly SettlementService $settlementService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Estorna uma baixa ativa. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.settlements.delete')) {
            return $error;
        }

        $resolved = $this->resolveFinancialSettlement($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        $reason = trim((string) $request->string('reason', 'Estorno via assistente IA'));
        $validator = Validator::make(
            ['reason' => $reason],
            (new ReverseSettlementRequest)->rules(),
        );

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Informe o motivo do estorno (mínimo de 3 caracteres).',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $this->settlementService->reverse($resolved, $reason);
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'financial_settlement_id' => $resolved->id,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_settlement_id' => $schema->string()->description('UUID da baixa'),
            'reason' => $schema->string()->description('Motivo do estorno'),
        ];
    }
}
