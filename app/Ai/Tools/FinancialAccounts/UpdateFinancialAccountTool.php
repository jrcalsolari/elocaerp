<?php

namespace App\Ai\Tools\FinancialAccounts;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\FinancialAccounts\Concerns\ResolvesFinancialAccounts;
use App\Http\Requests\Settings\Concerns\ValidatesFinancialAccountPayload;
use App\Http\Requests\Settings\UpdateFinancialAccountRequest;
use App\Models\FinancialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateFinancialAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesFinancialAccounts;
    use ValidatesFinancialAccountPayload;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza conta financeira. financial_account_id ou name para localizar.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.financial_accounts.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.financial_accounts.update')) {
            return $error;
        }

        $account = $this->resolveFinancialAccount($request, $this->context);

        if (! $account instanceof FinancialAccount) {
            return $account;
        }

        $payload = [];

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('type') && (string) $request->string('type') !== '') {
            $payload['type'] = trim((string) $request->string('type'));
        }

        foreach (['bank_code', 'agency', 'agency_digit', 'account_number', 'account_digit', 'wallet', 'wallet_variation', 'convenio', 'beneficiary_code', 'client_code', 'transmission_code', 'posto', 'ios', 'cnab_layout'] as $field) {
            if ($request->has($field)) {
                $payload[$field] = trim((string) $request->string($field)) ?: null;
            }
        }

        foreach (['next_our_number', 'next_remittance_number'] as $intField) {
            if ($request->has($intField)) {
                $payload[$intField] = (int) $request->integer($intField);
            }
        }

        foreach (['active', 'cnab_enabled'] as $boolField) {
            if ($request->has($boolField)) {
                $payload[$boolField] = $request->boolean($boolField);
            }
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $rules = $this->financialAccountRules($account->id, false);
        $formRequest = new UpdateFinancialAccountRequest;
        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $account->update($validator->validated());

        return $this->json([
            'success' => true,
            'financial_account_id' => $account->id,
            'name' => $account->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'financial_account_id' => $account->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'financial_account_id' => $schema->string()->description('UUID da conta'),
            'name' => $schema->string()->description('Nome para localizar ou alterar'),
            'type' => $schema->string(),
            'bank_code' => $schema->string(),
            'agency' => $schema->string(),
            'agency_digit' => $schema->string(),
            'account_number' => $schema->string(),
            'account_digit' => $schema->string(),
            'cnab_enabled' => $schema->boolean(),
            'cnab_layout' => $schema->string(),
            'wallet' => $schema->string(),
            'wallet_variation' => $schema->string(),
            'convenio' => $schema->string(),
            'beneficiary_code' => $schema->string(),
            'client_code' => $schema->string(),
            'transmission_code' => $schema->string(),
            'posto' => $schema->string(),
            'ios' => $schema->string(),
            'next_our_number' => $schema->integer(),
            'next_remittance_number' => $schema->integer(),
            'active' => $schema->boolean(),
        ];
    }
}
