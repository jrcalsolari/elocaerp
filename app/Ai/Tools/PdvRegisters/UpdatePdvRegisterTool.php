<?php

namespace App\Ai\Tools\PdvRegisters;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\Concerns\ConfirmsBeforeMutating;
use App\Ai\Tools\PdvRegisters\Concerns\ResolvesPdvRegisterLookups;
use App\Http\Requests\Settings\UpdatePdvRegisterRequest;
use App\Models\PdvRegister;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePdvRegisterTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use ConfirmsBeforeMutating;
    use ResolvesPdvRegisterLookups;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Atualiza caixa PDV.';
    }

    protected function mutationPermission(): string
    {
        return 'settings.pdv_registers.update';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_registers.update')) {
            return $error;
        }

        $register = $this->resolveRegister($request);

        if (is_string($register)) {
            return $register;
        }

        $payload = [];

        if ($request->has('name') && (string) $request->string('name') !== '') {
            $payload['name'] = trim((string) $request->string('name'));
        }

        if ($request->has('code')) {
            $payload['code'] = trim((string) $request->string('code')) ?: null;
        }

        if ($request->has('branch_id') || $request->has('branch_name')) {
            $branchId = $this->resolveBranchId($request);

            if ($branchId === null) {
                return $this->json(['error' => 'Filial não encontrada.']);
            }

            $payload['branch_id'] = $branchId;
        }

        if ($request->has('financial_account_id') || $request->has('financial_account_name')) {
            $accountId = $this->resolveFinancialAccountId($request);

            if ($accountId === null) {
                return $this->json(['error' => 'Conta caixa não encontrada.']);
            }

            $payload['financial_account_id'] = $accountId;
        }

        if ($request->has('active')) {
            $payload['active'] = $request->boolean('active');
        }

        if ($payload === []) {
            return $this->json(['error' => 'Nenhum campo para atualizar.']);
        }

        $payload['branch_id'] = $payload['branch_id'] ?? $register->branch_id;
        $payload['financial_account_id'] = $payload['financial_account_id'] ?? $register->financial_account_id;

        $formRequest = new UpdatePdvRegisterRequest;
        $rules = $formRequest->rules();
        $rules['name'] = ['sometimes', ...array_slice($rules['name'], 1)];

        $validator = Validator::make($payload, $rules, $formRequest->messages());

        if ($validator->fails()) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validator->errors()->all()]);
        }

        $register->update($validator->validated());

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

    private function resolveRegister(Request $request): PdvRegister|string
    {
        $registerId = (string) $request->string('pdv_register_id');

        if ($registerId === '' || ! Str::isUuid($registerId)) {
            $stored = $this->context->pdvRegisterEntity()['id'] ?? null;
            $registerId = is_string($stored) ? $stored : '';
        }

        if ($registerId !== '' && Str::isUuid($registerId)) {
            $register = PdvRegister::query()->find($registerId);

            if ($register) {
                return $register;
            }
        }

        $name = trim((string) $request->string('name'));

        if ($name !== '') {
            $register = PdvRegister::query()->where('name', $name)->first();

            if ($register) {
                return $register;
            }
        }

        return $this->json(['error' => 'Caixa não encontrado. Use QueryPdvRegistersTool.']);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'pdv_register_id' => $schema->string()->description('UUID do caixa'),
            'name' => $schema->string(),
            'code' => $schema->string(),
            'branch_id' => $schema->string(),
            'branch_name' => $schema->string(),
            'financial_account_id' => $schema->string(),
            'financial_account_name' => $schema->string(),
            'active' => $schema->boolean(),
        ];
    }
}
