<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\FiscalInterstateRate;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeleteInterstateRateTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui alíquota interestadual do catálogo central. Confirmação na UI.';
    }

    public function shouldRequestApproval(Request $request): ?Approval
    {
        if ($this->mustExecuteImmediately($request)) {
            return null;
        }

        return $this->approvalRequirement ?? Approval::required();
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('fiscal.interstate_rates.delete')) {
            return $error;
        }

        $interstateRateId = (string) $request->string('interstate_rate_id');

        if ($interstateRateId === '' || ! Str::isUuid($interstateRateId)) {
            $stored = $this->context->interstateRateEntity()['id'] ?? null;
            $interstateRateId = is_string($stored) ? $stored : '';
        }

        if ($interstateRateId === '' || ! Str::isUuid($interstateRateId)) {
            return $this->json(['error' => 'interstate_rate_id inválido.']);
        }

        $rate = FiscalInterstateRate::query()->find($interstateRateId);

        if (! $rate) {
            return $this->json(['error' => 'Alíquota interestadual não encontrada.']);
        }

        $label = "{$rate->origin_state} → {$rate->dest_state}";

        try {
            app(EntityDeletionService::class)->delete($rate);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'interstate_rate_id' => $interstateRateId,
            'label' => $label,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'interstate_rate_id' => $schema->string()->description('UUID da alíquota')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        $interstateRateId = (string) $request->string('interstate_rate_id');

        if ($interstateRateId === '' || ! Str::isUuid($interstateRateId)) {
            $stored = $this->context->interstateRateEntity()['id'] ?? null;
            $interstateRateId = is_string($stored) ? $stored : '';
        }

        return ! FiscalInterstateRate::query()->find($interstateRateId);
    }
}
