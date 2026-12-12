<?php

namespace App\Ai\Tools\InterstateRates;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\FiscalInterstateRatePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\FiscalInterstateRate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateInterstateRateTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FiscalInterstateRatePayloadValidator $validator,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza alíquota interestadual. interstate_rate_id via QueryInterstateRatesTool ou entities.interstate_rate.id.';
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
        if ($error = $this->checkPermission('fiscal.interstate_rates.update')) {
            return $error;
        }

        $interstateRateId = (string) $request->string('interstate_rate_id');

        if ($interstateRateId === '' || ! Str::isUuid($interstateRateId)) {
            $stored = $this->context->interstateRateEntity()['id'] ?? null;
            $interstateRateId = is_string($stored) ? $stored : '';
        }

        $rate = FiscalInterstateRate::query()->find($interstateRateId);

        if (! $rate) {
            return $this->json(['error' => 'Alíquota interestadual não encontrada.']);
        }

        $validation = $this->validator->validateForUpdate($request->array('payload'));

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $rate->update($validation['payload']);

        return $this->json([
            'success' => true,
            'interstate_rate_id' => $rate->id,
            'origin_state' => $rate->fresh()->origin_state,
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
            'interstate_rate_id' => $schema->string()->description('UUID da alíquota'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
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
