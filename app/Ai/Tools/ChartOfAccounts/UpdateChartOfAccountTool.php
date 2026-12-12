<?php

namespace App\Ai\Tools\ChartOfAccounts;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\ChartOfAccounts\Concerns\ResolvesChartOfAccounts;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\UpdateChartOfAccountRequest;
use App\Models\ChartOfAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateChartOfAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesChartOfAccounts;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza conta contábil. chart_of_account_id ou code para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.chart_of_accounts.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.chart_of_accounts.update')) {
            return $error;
        }

        $account = $this->resolveChartOfAccount($request, $this->context);

        if (! $account instanceof ChartOfAccount) {
            return $account;
        }

        $payload = [];

        if ($request->has('code') && (string) $request->string('code') !== '') {
            $payload['code'] = trim((string) $request->string('code'));
        }

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('type') && (string) $request->string('type') !== '') {
            $payload['type'] = trim((string) $request->string('type'));
        }

        if ($request->has('dre_group')) {
            $payload['dre_group'] = trim((string) $request->string('dre_group')) ?: null;
        }

        if ($request->has('parent_id') || $request->has('parent_code')) {
            $payload['parent_id'] = $this->resolveParentId($request);
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $rules = [
            'code' => ['sometimes', 'required', 'string', 'max:20', Rule::unique('chart_of_accounts', 'code')->ignore($account)],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', 'string', 'max:30', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'dre_group' => ['nullable', 'string', 'max:100'],
            'parent_id' => ['nullable', 'uuid', 'exists:chart_of_accounts,id'],
            'active' => ['boolean'],
        ];
        $formRequest = new UpdateChartOfAccountRequest;
        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $account->update($validator->validated());

        return $this->json([
            'success' => true,
            'chart_of_account_id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'chart_of_account_id' => $account->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'chart_of_account_id' => $schema->string()->description('UUID da conta'),
            'code' => $schema->string()->description('Código para localizar ou alterar'),
            'name' => $schema->string(),
            'type' => $schema->string()->description('asset|liability|equity|revenue|expense'),
            'dre_group' => $schema->string(),
            'parent_id' => $schema->string(),
            'parent_code' => $schema->string(),
            'active' => $schema->boolean(),
        ];
    }
}
