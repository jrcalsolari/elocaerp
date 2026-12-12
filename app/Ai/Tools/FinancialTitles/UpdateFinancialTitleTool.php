<?php

namespace App\Ai\Tools\FinancialTitles;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\FinancialTitles\Concerns\ResolvesFinancialTitles;
use App\Enums\EntityType;
use App\Enums\FormRequiredScope;
use App\Services\Financial\FinancialTitleService;
use App\Services\Form\FormRequiredFieldService;
use App\Support\Authorization\FinancialTitlePermissions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateFinancialTitleTool implements Approvable, Tool
{
    use InteractsWithApprovals;
    use ResolvesFinancialTitles;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly FinancialTitleService $titleService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Altera um título em aberto (descrição, valor, vencimento, cliente, forma de pagamento, plano de contas, centro de custo). Exige confirmação na UI. Não use para consultar.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('financial.titles.update')) {
            return $error;
        }

        $resolved = $this->resolveFinancialTitle($request, $this->context);

        if (is_string($resolved)) {
            return $resolved;
        }

        if (! FinancialTitlePermissions::allows($this->user(), 'update', $resolved->type)) {
            return $this->json(['error' => 'Seu perfil não pode fazer isso neste tipo de título (contas a pagar/receber).']);
        }

        $payload = array_filter([
            'partner_id' => $request->has('partner_id') ? (string) $request->string('partner_id') : null,
            'description' => $request->has('description') ? trim((string) $request->string('description')) : null,
            'amount' => $request->has('amount') ? (float) $request->float('amount') : null,
            'due_date' => $request->has('due_date') ? (string) $request->string('due_date') : null,
            'issue_date' => $request->has('issue_date') ? (string) $request->string('issue_date') : null,
            'payment_method_id' => $request->has('payment_method_id') ? (string) $request->string('payment_method_id') : null,
            'chart_of_account_id' => $request->has('chart_of_account_id') ? (string) $request->string('chart_of_account_id') : null,
            'cost_center_id' => $request->has('cost_center_id') ? (string) $request->string('cost_center_id') : null,
        ], fn ($value) => $value !== null && $value !== '');

        if ($payload === []) {
            return $this->json(['error' => 'Informe ao menos um campo para atualizar.']);
        }

        $merged = array_merge([
            'partner_id' => $resolved->partner_id,
            'description' => $resolved->description,
            'amount' => (float) $resolved->amount,
            'due_date' => $resolved->due_date?->format('Y-m-d'),
            'issue_date' => $resolved->issue_date?->format('Y-m-d'),
            'payment_method_id' => $resolved->payment_method_id,
            'chart_of_account_id' => $resolved->chart_of_account_id,
            'cost_center_id' => $resolved->cost_center_id,
        ], $payload);

        $rules = app(FormRequiredFieldService::class)->mergeRequired([
            'partner_id' => ['nullable', 'exists:partners,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'due_date' => ['required', 'date'],
            'issue_date' => ['nullable', 'date'],
            'payment_method_id' => ['nullable', 'exists:payment_methods,id'],
            'chart_of_account_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'cost_center_id' => ['nullable', 'exists:cost_centers,id'],
        ], EntityType::FinancialTitle, FormRequiredScope::forFinancialTitleType($resolved->type));

        $validator = Validator::make($merged, $rules);

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $title = $this->titleService->update($resolved, $validator->validated());
        } catch (InvalidArgumentException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'financial_title_id' => $title->id,
            'description' => $title->description,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'financial_title_id' => $title->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_title_id' => $schema->string()->description('UUID do título. Se omitido, use description única'),
            'description' => $schema->string()->description('Nova descrição, ou texto para localizar o título quando não houver id'),
            'amount' => $schema->number()->description('Novo valor total'),
            'due_date' => $schema->string()->description('Novo vencimento YYYY-MM-DD'),
            'partner_id' => $schema->string()->description('UUID do novo cliente ou fornecedor'),
            'payment_method_id' => $schema->string()->description('UUID da forma de pagamento'),
            'chart_of_account_id' => $schema->string()->description('UUID do plano de contas'),
            'cost_center_id' => $schema->string()->description('UUID do centro de custo'),
        ];
    }
}
