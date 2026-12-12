<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Support\PriceTablePayloadValidator;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PriceTable;
use App\Services\Commercial\PriceTableService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdatePriceTableTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PriceTablePayloadValidator $validator,
        private readonly PriceTableService $priceTableService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Atualiza metadados da tabela (nome, vigência, padrão). Não altera itens — use UpsertPriceTableItemsTool.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.price_tables.update')) {
            return $error;
        }

        $table = $this->resolveTable($request);

        if (! $table instanceof PriceTable) {
            return $table;
        }

        $payload = $request->array('payload');
        unset($payload['items']);

        $merged = array_merge($table->only([
            'name', 'purpose', 'currency', 'active', 'is_default', 'valid_from', 'valid_until', 'period_brackets',
        ]), $payload);

        if ($merged['purpose'] instanceof \BackedEnum) {
            $merged['purpose'] = $merged['purpose']->value;
        }

        $validation = $this->validator->validate($merged);

        if (! $validation['valid']) {
            return $this->json(['error' => 'Validação falhou.', 'details' => $validation['errors']]);
        }

        $updated = $this->priceTableService->update($table, $validation['payload']);

        return $this->json([
            'success' => true,
            'price_table_id' => $updated->id,
            'name' => $updated->name,
            'preview' => $this->validator->previewRows($validation['payload']),
            'ui_actions' => [
                ['type' => 'reload_list'],
                ['type' => 'open_record', 'price_table_id' => $updated->id],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'price_table_id' => $schema->string()->description('UUID da tabela'),
            'payload' => $schema->object()->description('Campos a alterar')->required(),
        ];
    }

    private function resolveTable(Request $request): PriceTable|string
    {
        $tableId = (string) $request->string('price_table_id');

        if ($tableId === '' || ! Str::isUuid($tableId)) {
            $stored = $this->context->priceTableEntity()['id'] ?? null;
            $tableId = is_string($stored) ? $stored : '';
        }

        $table = PriceTable::query()->find($tableId);

        if (! $table) {
            return $this->json(['error' => 'Tabela não encontrada.']);
        }

        return $table;
    }
}
