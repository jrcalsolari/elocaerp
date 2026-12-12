<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Enums\FinancialTitleType;
use App\Http\Requests\Financial\StoreFinancialTitleRequest;
use App\Services\Financial\FinancialTitleService;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateFinancialTitleTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FinancialTitleService $titleService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cria um título na direção da tela (receber ou pagar). Exige confirmação na UI. Não use para consultar saldo, listar ou resumir.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.create')) {
            return $error;
        }

        $direction = $this->context->financialTitleDirection() ?? 'receivable';
        $type = $direction === 'payable' ? FinancialTitleType::Payable : FinancialTitleType::Receivable;

        if (! FinancialTitlePermissions::allows($this->user(), 'create', $type)) {
            return $this->json(['error' => 'Seu perfil não pode criar este tipo de título (contas a pagar/receber).']);
        }

        $payload = array_filter([
            'type' => $type->value,
            'partner_id' => $request->has('partner_id') ? (string) $request->string('partner_id') : null,
            'description' => $request->has('description') ? trim((string) $request->string('description')) : null,
            'amount' => $request->has('amount') ? (float) $request->float('amount') : null,
            'due_date' => $request->has('due_date') ? (string) $request->string('due_date') : null,
            'issue_date' => $request->has('issue_date') ? (string) $request->string('issue_date') : null,
            'payment_method_id' => $request->has('payment_method_id') ? (string) $request->string('payment_method_id') : null,
            'chart_of_account_id' => $request->has('chart_of_account_id') ? (string) $request->string('chart_of_account_id') : null,
            'cost_center_id' => $request->has('cost_center_id') ? (string) $request->string('cost_center_id') : null,
        ], fn ($value) => $value !== null && $value !== '');

        $formRequest = StoreFinancialTitleRequest::create('/', 'POST', $payload);
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        $title = $this->titleService->create($validator->validated());

        return $this->json([
            'success' => true,
            'financial_title_id' => $title->id,
            'description' => $title->description,
            'amount' => (float) $title->amount,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'financial_title_id' => $title->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'partner_id' => $schema->string()->description('UUID do cliente (receber) ou fornecedor (pagar)'),
            'description' => $schema->string()->description('Descrição do título'),
            'amount' => $schema->number()->description('Valor total, maior que zero')->required(),
            'due_date' => $schema->string()->description('Vencimento YYYY-MM-DD')->required(),
            'issue_date' => $schema->string()->description('Emissão YYYY-MM-DD'),
            'payment_method_id' => $schema->string()->description('UUID da forma de pagamento prevista'),
            'chart_of_account_id' => $schema->string()->description('UUID do plano de contas'),
            'cost_center_id' => $schema->string()->description('UUID do centro de custo'),
        ];
    }
}
