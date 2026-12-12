<?php

namespace App\Ai\Tools\PdvRegisters;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\PdvRegisters\Concerns\ResolvesPdvRegisterLookups;
use App\Http\Requests\Settings\StorePdvRegisterRequest;
use App\Models\PdvRegister;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePdvRegisterTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesPdvRegisterLookups;

    public function description(): Stringable|string
    {
        return 'Cria caixa PDV (pede confirmação na interface).';
    }

    protected function mutationPermission(): string
    {
        return 'settings.pdv_registers.create';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_registers.create')) {
            return $error;
        }

        $branchId = $this->resolveBranchId($request);
        $financialAccountId = $this->resolveFinancialAccountId($request);

        if ($branchId === null) {
            return $this->json(['error' => 'Filial não encontrada. Informe branch_name ou branch_id.']);
        }

        if ($financialAccountId === null) {
            return $this->json(['error' => 'Conta caixa não encontrada. Informe financial_account_name ou financial_account_id.']);
        }

        $payload = [
            'name' => trim((string) $request->string('name')),
            'code' => trim((string) $request->string('code')) ?: null,
            'branch_id' => $branchId,
            'financial_account_id' => $financialAccountId,
            'active' => $request->has('active') ? $request->boolean('active') : true,
        ];

        $formRequest = new StorePdvRegisterRequest;
        $validator = Validator::make($payload, $formRequest->rules(), $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $register = PdvRegister::query()->create($validator->validated());

        return $this->json([
            'success' => true,
            'pdv_register_id' => $register->id,
            'name' => $register->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'pdv_register_id' => $register->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string()->description('Nome do caixa')->required(),
            'code' => $schema->string()->description('Código opcional'),
            'branch_id' => $schema->string()->description('UUID da filial'),
            'branch_name' => $schema->string()->description('Nome da filial para lookup'),
            'financial_account_id' => $schema->string()->description('UUID da conta caixa'),
            'financial_account_name' => $schema->string()->description('Nome da conta caixa para lookup'),
            'active' => $schema->boolean(),
        ];
    }
}
