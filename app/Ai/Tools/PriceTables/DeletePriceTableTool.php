<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Exceptions\DeletionBlockedException;
use App\Models\PriceTable;
use App\Services\Deletion\EntityDeletionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class DeletePriceTableTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Exclui tabela de preço. Confirmação na UI.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.price_tables.delete')) {
            return $error;
        }

        $tableId = (string) $request->string('price_table_id');

        if ($tableId === '' || ! Str::isUuid($tableId)) {
            $stored = $this->context->priceTableEntity()['id'] ?? null;
            $tableId = is_string($stored) ? $stored : '';
        }

        $table = PriceTable::query()->find($tableId);

        if (! $table) {
            return $this->json(['error' => 'Tabela não encontrada.']);
        }

        try {
            app(EntityDeletionService::class)->delete($table);
        } catch (DeletionBlockedException $exception) {
            return $this->json(['error' => $exception->getMessage()]);
        }

        return $this->json([
            'success' => true,
            'price_table_id' => $table->id,
            'name' => $table->name,
            'ui_actions' => [
                ['type' => 'reload_list'],
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'price_table_id' => $schema->string()->description('UUID da tabela')->required(),
        ];
    }
}
