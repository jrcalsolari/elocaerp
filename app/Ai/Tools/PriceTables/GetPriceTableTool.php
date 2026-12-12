<?php

namespace App\Ai\Tools\PriceTables;

use App\Ai\Support\AiAssistantContext;
use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PriceTable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class GetPriceTableTool implements Tool
{
    use AuthorizesErpTool;

    public function __construct(
        private readonly AiAssistantContext $context,
    ) {}

    public function description(): Stringable|string
    {
        return 'Carrega tabela de preço com itens. price_table_id ou entities.price_table.id.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('commercial.price_tables.view')) {
            return $error;
        }

        $tableId = (string) $request->string('price_table_id');

        if ($tableId === '' || ! Str::isUuid($tableId)) {
            $stored = $this->context->priceTableEntity()['id'] ?? null;
            $tableId = is_string($stored) ? $stored : '';
        }

        if ($tableId === '' || ! Str::isUuid($tableId)) {
            return $this->json(['error' => 'price_table_id inválido.']);
        }

        $table = PriceTable::query()
            ->with(['items.product:id,name,sku', 'items.periods'])
            ->find($tableId);

        if (! $table) {
            return $this->json(['error' => 'Tabela não encontrada.']);
        }

        return $this->json([
            'price_table' => [
                'id' => $table->id,
                'name' => $table->name,
                'purpose' => $table->purpose->value,
                'active' => $table->active,
                'is_default' => $table->is_default,
                'valid_from' => $table->valid_from?->format('Y-m-d'),
                'valid_until' => $table->valid_until?->format('Y-m-d'),
                'period_brackets' => $table->period_brackets ?? [],
                'items' => $table->items->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'product_name' => $item->product?->name,
                    'sku' => $item->product?->sku,
                    'unit_price' => $item->unit_price,
                    'min_quantity' => $item->min_quantity,
                    'periods' => $item->periods->map(fn ($period) => [
                        'up_to_days' => $period->up_to_days,
                        'unit_price' => $period->unit_price,
                    ])->all(),
                ])->all(),
            ],
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'price_table_id' => $schema->string()->description('UUID da tabela'),
        ];
    }
}
