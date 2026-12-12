<?php

namespace App\Ai\Tools\ChartOfAccounts;

use App\Ai\Tools\ChartOfAccounts\Concerns\ResolvesChartOfAccounts;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreChartOfAccountRequest;
use App\Models\ChartOfAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateChartOfAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesChartOfAccounts;

    public function description(): Stringable|string
    {
        return 'Cria conta contábil (pede confirmação na interface). Código deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.chart_of_accounts.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.chart_of_accounts.create')) {
            return $error;
        }

        $parentId = $this->resolveParentId($request);

        $payload = [
            'code' => trim((string) $request->string('code')),
            'name' => trim((string) $request->string('name')),
            'type' => trim((string) $request->string('type')),
            'dre_group' => trim((string) $request->string('dre_group')) ?: null,
            'parent_id' => $parentId,
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        if ($payload['type'] === '') {
            $payload['type'] = 'revenue';
        }

        $formRequest = new StoreChartOfAccountRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $account = ChartOfAccount::query()->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $exception->errors()]);
        }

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
            'code' => $schema->string()->description('Código único, ex: 3.1')->required(),
            'name' => $schema->string()->description('Nome descritivo')->required(),
            'type' => $schema->string()->description('asset|liability|equity|revenue|expense'),
            'dre_group' => $schema->string()->description('Grupo DRE'),
            'parent_id' => $schema->string()->description('UUID da conta pai'),
            'parent_code' => $schema->string()->description('Código da conta pai'),
            'active' => $schema->boolean()->description('Padrão true'),
        ];
    }
}
