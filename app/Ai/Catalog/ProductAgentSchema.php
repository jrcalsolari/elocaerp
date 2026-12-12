<?php

namespace App\Ai\Catalog;

use App\Enums\ControlMode;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\TaxGroup;
use App\Support\Tql\ProductTqlFields;

final class ProductAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'products',
            'modelo' => [
                'tabela' => 'products',
                'is_service' => false,
                'campos_essenciais' => [
                    'name' => 'Nome do produto (obrigatório)',
                    'sku' => 'SKU/código interno (opcional, único)',
                    'control_mode' => 'Modo de controle: '.implode(', ', array_map(fn (ControlMode $m) => $m->value, ControlMode::cases())),
                    'unit' => 'Unidade de estoque (código em product_units, ex: UN)',
                    'sale_unit' => 'Unidade de venda (opcional)',
                    'sale_price' => 'Preço de venda',
                    'cost_price' => 'Preço de custo',
                    'category_id' => 'UUID da categoria',
                    'default_tax_group_id' => 'UUID do grupo tributário',
                    'ncm_id' => 'UUID do NCM',
                    'status' => 'active ou inactive',
                    'sale_enabled' => 'Disponível para venda',
                    'rental_enabled' => 'Disponível para locação',
                    'pdv_enabled' => 'Disponível no PDV',
                    'tracks_stock' => 'Controla estoque',
                ],
                'opcionais_avancados' => [
                    'variants' => 'Variações (sku, name, sale_price)',
                    'suppliers' => 'Fornecedores (partner_id, cost_price)',
                    'bom_items' => 'Composição/BOM',
                    'custom_fields' => 'Campos extras do tenant',
                ],
            ],
            'lookups' => [
                'product_units' => ProductUnit::query()->where('active', true)->orderBy('code')->get(['code', 'name'])->all(),
                'categories' => ProductCategory::query()->orderBy('name')->get(['id', 'name'])->all(),
                'tax_groups' => TaxGroup::query()->orderBy('name')->get(['id', 'name'])->all(),
            ],
            'consulta' => [
                'tql_fields' => array_keys(ProductTqlFields::definitions()),
            ],
            'tools' => [
                'get_product_schema' => 'Schema e lookups',
                'query_products' => 'Contar/listar produtos',
                'lookup_products' => 'Buscar por nome/SKU → UUID',
                'get_product' => 'Cadastro completo',
                'resolve_product_lookups' => 'Resolver nomes/códigos → IDs',
                'create_product' => 'Cadastrar (confirmação UI)',
                'update_product' => 'Atualizar (confirmação UI)',
                'delete_product' => 'Excluir (confirmação UI)',
                'propose_product_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'product_id' => 'UUID retornado por lookup_products ou create_product',
                'sku' => 'Código único — use lookup antes de criar duplicata',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
