<?php

namespace App\Ai\Tools\Warehouses;

use App\Ai\Support\WarehouseLookupResolver;
use App\Ai\Support\WarehousePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\Warehouse;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateWarehouseTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly WarehousePayloadValidator $validator,
        private readonly WarehouseLookupResolver $lookupResolver,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cadastra depósito novo. Consulte GetWarehouseSchemaTool. '
            .'LookupWarehousesTool(code) detecta duplicata. ResolveWarehouseLookupsTool para filial. Payload válido gera preview; confirmação na UI.';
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
        if ($error = $this->checkPermission('settings.warehouses.create')) {
            return $error;
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return $this->json([
                'error' => 'Não foi possível resolver: '.implode('; ', $resolved['unresolved']),
            ]);
        }

        $payload = $resolved['payload'];

        if ($blocker = $this->duplicateCodeBlocker($payload)) {
            return $this->json($blocker);
        }

        if (! isset($payload['branch_id'])) {
            return $this->json([
                'error' => 'Informe branch_id ou branch_name. Use ResolveWarehouseLookupsTool.',
            ]);
        }

        $validation = $this->validator->validateForCreate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $warehouse = Warehouse::query()->create($validation['payload']);

        return $this->json([
            'success' => true,
            'warehouse_id' => $warehouse->id,
            'name' => $warehouse->name,
            'code' => $warehouse->code,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'warehouse_id' => $warehouse->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados do depósito (code, name, branch_id ou branch_name)')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('settings.warehouses.create')) {
            return true;
        }

        $payload = $request->array('payload');
        $resolved = $this->lookupResolver->resolve($payload);

        if ($resolved['unresolved'] !== []) {
            return true;
        }

        if (! isset($resolved['payload']['branch_id'])) {
            return true;
        }

        if ($this->duplicateCodeBlocker($resolved['payload']) !== null) {
            return true;
        }

        return ! $this->validator->validateForCreate($resolved['payload'])['valid'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function duplicateCodeBlocker(array $payload): ?array
    {
        $code = strtoupper(trim((string) ($payload['code'] ?? '')));

        if ($code === '') {
            return null;
        }

        $existing = Warehouse::query()->where('code', $code)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe depósito com este código.',
            'existing_warehouse_id' => $existing->id,
            'existing_warehouse_name' => $existing->name,
            'suggestion' => 'Use UpdateWarehouseTool para alterar o cadastro existente.',
        ];
    }
}
