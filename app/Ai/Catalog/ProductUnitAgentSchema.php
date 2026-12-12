<?php

namespace App\Ai\Catalog;

final class ProductUnitAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'product_units',
            'modelo' => [
                'tabela' => 'product_units',
                'campos' => [
                    'code' => 'Código curto único (obrigatório, max 10)',
                    'name' => 'Nome descritivo (obrigatório)',
                    'active' => 'Se a unidade pode ser usada em produtos',
                ],
            ],
            'tools' => [
                'get_product_unit_schema' => 'Este catálogo',
                'query_product_units' => 'Listar unidades existentes',
                'create_product_unit' => 'Criar (com confirmação na UI)',
                'update_product_unit' => 'Atualizar (com confirmação na UI)',
                'delete_product_unit' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'code' => 'Único no tenant — consulte query_product_units antes de criar',
            ],
        ];
    }
}
