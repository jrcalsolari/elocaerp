<?php

namespace App\Ai\Catalog;

use App\Enums\PriceTablePurpose;

final class PriceTableAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'price_tables',
            'modelo' => [
                'tabela' => 'price_tables',
                'campos' => [
                    'name' => 'Nome único da tabela (obrigatório)',
                    'purpose' => 'sale (venda) ou rental (locação)',
                    'currency' => 'Moeda ISO 3 letras (padrão BRL)',
                    'active' => 'Tabela ativa',
                    'is_default' => 'Tabela padrão do tipo',
                    'valid_from' => 'Vigência inicial (YYYY-MM-DD)',
                    'valid_until' => 'Vigência final',
                    'period_brackets' => 'Obrigatório se purpose=rental — array de dias (ex: [1,7,30])',
                ],
                'itens' => [
                    'product_id' => 'UUID do produto',
                    'unit_price' => 'Preço unitário (venda)',
                    'min_quantity' => 'Quantidade mínima',
                    'periods' => 'Para locação: [{up_to_days, unit_price}]',
                ],
            ],
            'purpose_labels' => collect(PriceTablePurpose::cases())
                ->mapWithKeys(fn (PriceTablePurpose $p) => [$p->value => $p->label()])
                ->all(),
            'tools' => [
                'get_price_table_schema' => 'Este catálogo',
                'query_price_tables' => 'Listar tabelas',
                'get_price_table' => 'Tabela com itens',
                'create_price_table' => 'Criar (confirmação UI)',
                'update_price_table' => 'Atualizar metadados (confirmação UI)',
                'upsert_price_table_items' => 'Incluir/alterar preços por SKU (confirmação UI)',
                'delete_price_table' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'RN-UNQ-COM-02' => 'Um item por (price_table_id, product_id, variant)',
                'sku' => 'Use lookup_products ou query_products para resolver product_id',
            ],
        ];
    }
}
