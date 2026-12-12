<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Support\FiscalInterstateRatePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FiscalInterstateRate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateInterstateRateTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly FiscalInterstateRatePayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra alíquota interestadual no catálogo central. Confirmação na UI.';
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
        if ($error = $this->checkPermission('fiscal.interstate_rates.create')) {
            return $error;
        }

        $validation = $this->validator->validateForCreate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $rate = FiscalInterstateRate::query()->create($validation['payload']);

        return $this->json([
            'success' => true,
            'interstate_rate_id' => $rate->id,
            'origin_state' => $rate->origin_state,
            'dest_state' => $rate->dest_state,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'interstate_rate_id' => $rate->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados da alíquota interestadual')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        return ! $this->validator->validateForCreate($request->array('payload'))['valid'];
    }
}
