<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Support\PriceTablePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\PriceTables\Concerns\ResolvesPriceTableItems;
use App\Models\PriceTable;
use App\Services\Commercial\PriceTableService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreatePriceTableTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesPriceTableItems;

    public function __construct(
        private readonly PriceTablePayloadValidator $validator,
        private readonly PriceTableService $priceTableService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Cria tabela de preço com itens opcionais. Itens podem usar sku em vez de product_id. Confirmação na UI.';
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
        if ($error = $this->checkPermission('commercial.price_tables.create')) {
            return $error;
        }

        $payload = $request->array('payload');

        if (isset($payload['items']) && is_array($payload['items'])) {
            $resolvedItems = $this->resolveItems($payload['items']);

            if ($resolvedItems['unresolved'] !== []) {
                return $this->json([
                    'error' => implode('; ', $resolvedItems['unresolved']),
                ]);
            }

            $payload['items'] = $resolvedItems['items'];
        }

        if ($blocker = $this->duplicateNameBlocker($payload)) {
            return $this->json($blocker);
        }

        $validation = $this->validator->validate($payload);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $table = $this->priceTableService->create($validation['payload']);

        return $this->json([
            'success' => true,
            'price_table_id' => $table->id,
            'name' => $table->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'price_table_id' => $table->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'payload' => $schema->object()->description('Dados da tabela e items[]')->required(),
        ];
    }

    private function mustExecuteImmediately(Request $request): bool
    {
        if ($this->checkPermission('commercial.price_tables.create')) {
            return true;
        }

        $payload = $request->array('payload');

        if (isset($payload['items']) && is_array($payload['items'])) {
            $resolvedItems = $this->resolveItems($payload['items']);

            if ($resolvedItems['unresolved'] !== []) {
                return true;
            }

            $payload['items'] = $resolvedItems['items'];
        }

        if ($this->duplicateNameBlocker($payload) !== null) {
            return true;
        }

        return ! $this->validator->validate($payload)['valid'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function duplicateNameBlocker(array $payload): ?array
    {
        $name = trim((string) ($payload['name'] ?? ''));

        if ($name === '') {
            return null;
        }

        $existing = PriceTable::query()->where('name', $name)->first();

        if (! $existing) {
            return null;
        }

        return [
            'error' => 'Já existe tabela com este nome.',
            'existing_price_table_id' => $existing->id,
            'suggestion' => 'Use UpdatePriceTableTool ou UpsertPriceTableItemsTool.',
        ];
    }
}
