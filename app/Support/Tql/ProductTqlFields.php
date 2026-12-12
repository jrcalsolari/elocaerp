<?php

namespace App\Support\Tql;

class ProductTqlFields
{
    /**
     * @return array<string, array{column: string, kind: string, values?: array<int, array{id: string, name: string}>}>
     */
    public static function definitions(): array
    {
        return [
            'name' => ['column' => 'name', 'kind' => 'text'],
            'sku' => ['column' => 'sku', 'kind' => 'text'],
            'description' => ['column' => 'description', 'kind' => 'text'],
            'unit' => ['column' => 'unit', 'kind' => 'text'],
            'gtin' => ['column' => 'gtin', 'kind' => 'text'],
            'ncm' => ['column' => 'ncm_id', 'kind' => 'relation'],
            'control_mode' => [
                'column' => 'control_mode',
                'kind' => 'select',
                'values' => [
                    ['id' => 'serialized', 'name' => 'Seriado'],
                    ['id' => 'quantity_tracked', 'name' => 'Quantidade'],
                    ['id' => 'quantity_untracked', 'name' => 'Sem controle'],
                    ['id' => 'kit', 'name' => 'Kit'],
                    ['id' => 'property', 'name' => 'Imóvel/ativo'],
                ],
            ],
            'status' => [
                'column' => 'status',
                'kind' => 'select',
                'values' => [
                    ['id' => 'active', 'name' => 'Ativo'],
                    ['id' => 'inactive', 'name' => 'Inativo'],
                ],
            ],
            'sale_price' => ['column' => 'sale_price', 'kind' => 'number'],
            'cost_price' => ['column' => 'cost_price', 'kind' => 'number'],
            'stock_min' => ['column' => 'stock_min', 'kind' => 'number'],
            'stock_max' => ['column' => 'stock_max', 'kind' => 'number'],
            'tracks_stock' => ['column' => 'tracks_stock', 'kind' => 'bool'],
            'field_catalog' => ['column' => 'field_catalog', 'kind' => 'bool'],
            'pdv_enabled' => ['column' => 'pdv_enabled', 'kind' => 'bool'],
            'category' => ['column' => 'category_id', 'kind' => 'relation'],
            'default_tax_group' => ['column' => 'default_tax_group_id', 'kind' => 'relation'],
            'created_at' => ['column' => 'created_at', 'kind' => 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'name' => 'Nome',
            'sku' => 'SKU',
            'description' => 'Descrição',
            'unit' => 'Unidade',
            'gtin' => 'GTIN',
            'ncm' => 'NCM',
            'control_mode' => 'Modo de controle',
            'status' => 'Situação',
            'sale_price' => 'Preço de venda',
            'cost_price' => 'Preço de custo',
            'stock_min' => 'Estoque mínimo',
            'stock_max' => 'Estoque máximo',
            'tracks_stock' => 'Controla estoque',
            'field_catalog' => 'Catálogo Field',
            'pdv_enabled' => 'PDV habilitado',
            'category' => 'Categoria',
            'default_tax_group' => 'Grupo tributário',
            'created_at' => 'Cadastrado em',
        ];
    }
}
