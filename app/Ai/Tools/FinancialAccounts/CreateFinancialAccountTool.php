<?php

namespace App\Ai\Tools\FinancialAccounts;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Http\Requests\Settings\StoreFinancialAccountRequest;
use App\Models\FinancialAccount;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateFinancialAccountTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;

    public function description(): Stringable|string
    {
        return 'Cria conta financeira (pede confirmação na interface). Nome deve ser único.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.financial_accounts.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.financial_accounts.create')) {
            return $error;
        }

        $payload = $this->buildPayload($request);

        $formRequest = new StoreFinancialAccountRequest;
        $validator = Validator::make($payload, $formRequest->rules());

        if ($validator->fails()) {
            return $this->json([
                'error' => 'Validação falhou.',
                'details' => $validator->errors()->all(),
            ]);
        }

        try {
            $account = FinancialAccount::query()->create($validator->validated());
        } catch (ValidationException $exception) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $exception->errors()]);
        }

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
            'name' => $schema->string()->description('Nome único')->required(),
            'type' => $schema->string()->description('bank|cash|investment'),
            'bank_code' => $schema->string(),
            'agency' => $schema->string(),
            'agency_digit' => $schema->string(),
            'account_number' => $schema->string(),
            'account_digit' => $schema->string(),
            'cnab_enabled' => $schema->boolean(),
            'cnab_layout' => $schema->string()->description('240 ou 400'),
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

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(Request $request): array
    {
        $payload = [
            'name' => trim((string) $request->string('name')),
            'type' => trim((string) $request->string('type')) ?: 'bank',
            'active' => $request->has('active') ? $request->boolean('active') : true,
            'cnab_enabled' => $request->has('cnab_enabled') ? $request->boolean('cnab_enabled') : false,
        ];

        foreach (['bank_code', 'agency', 'agency_digit', 'account_number', 'account_digit', 'wallet', 'wallet_variation', 'convenio', 'beneficiary_code', 'client_code', 'transmission_code', 'posto', 'ios', 'cnab_layout'] as $field) {
            if ($request->has($field) && (string) $request->string($field) !== '') {
                $payload[$field] = trim((string) $request->string($field));
            }
        }

        foreach (['next_our_number', 'next_remittance_number'] as $intField) {
            if ($request->has($intField)) {
                $payload[$intField] = (int) $request->integer($intField);
            }
        }

        return $payload;
    }
}
