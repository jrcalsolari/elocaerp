<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Ai\Tools\PriceTables\Concerns\ResolvesPriceTableItems;
use App\Models\PriceTable;
use App\Services\Commercial\PriceTableService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpsertPriceTableItemsTool implements Approvable, Tool
{
    use AuthorizesErpTool;
    use InteractsWithApprovals;
    use ResolvesPriceTableItems;

    public function __construct(
        private readonly AiAssistantContext $context,
        private readonly PriceTableService $priceTableService,
    ) {
        $this->requireApproval('Aguardando confirmação na interface.');
    }

    public function description(): Stringable|string
    {
        return 'Inclui ou atualiza preços de produtos na tabela. Itens podem usar sku. Confirmação na UI.';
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

        $items = $request->array('items');

        if ($items === []) {
            return $this->json(['error' => 'Informe ao menos um item.']);
        }

        $resolvedItems = $this->resolveItems($items);

        if ($resolvedItems['unresolved'] !== []) {
            return $this->json(['error' => implode('; ', $resolvedItems['unresolved'])]);
        }

        $existingItems = $table->items()->with('periods')->get()->keyBy('product_id');
        $mergedItems = [];

        foreach ($existingItems as $productId => $existing) {
            $mergedItems[] = [
                'id' => $existing->id,
                'product_id' => $productId,
                'unit_price' => $existing->unit_price,
                'min_quantity' => $existing->min_quantity,
                'periods' => $existing->periods->map(fn ($period) => [
                    'up_to_days' => $period->up_to_days,
                    'unit_price' => $period->unit_price,
                ])->all(),
            ];
        }

        foreach ($resolvedItems['items'] as $incoming) {
            $found = false;

            foreach ($mergedItems as &$merged) {
                if ($merged['product_id'] === $incoming['product_id']) {
                    $merged = array_merge($merged, array_filter($incoming, fn ($v) => $v !== null));
                    $found = true;
                    break;
                }
            }
            unset($merged);

            if (! $found) {
                $mergedItems[] = $incoming;
            }
        }

        $updated = $this->priceTableService->update($table, ['items' => $mergedItems]);

        return $this->json([
            'success' => true,
            'price_table_id' => $updated->id,
            'name' => $updated->name,
            'items_updated' => count($resolvedItems['items']),
            'preview' => [
                ['label' => 'Tabela', 'value' => $updated->name, 'source' => 'usuario'],
                ['label' => 'Itens alterados', 'value' => count($resolvedItems['items']), 'source' => 'usuario'],
            ],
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
            'items' => $schema->array()->description('Itens com sku ou product_id e unit_price/periods')->required(),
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
