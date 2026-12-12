<?php

namespace App\Support\Tql;

class ServiceTqlFields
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
            'category' => ['column' => 'category_id', 'kind' => 'relation'],
            'service_activity' => ['column' => 'service_activity_id', 'kind' => 'relation'],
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
            'sku' => 'Código',
            'description' => 'Descrição',
            'unit' => 'Unidade',
            'status' => 'Situação',
            'sale_price' => 'Preço de venda',
            'cost_price' => 'Preço de custo',
            'category' => 'Categoria',
            'service_activity' => 'Atividade de serviço',
            'created_at' => 'Cadastrado em',
        ];
    }
}
