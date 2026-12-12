<?php

namespace App\Ai\Catalog;

use App\Enums\ControlMode;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\ServiceActivity;
use App\Support\Tql\ServiceTqlFields;

final class ServiceAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'services',
            'modelo' => [
                'tabela' => 'products',
                'is_service' => true,
                'control_mode' => ControlMode::Service->value,
                'campos_essenciais' => [
                    'name' => 'Nome do serviço (obrigatório)',
                    'sku' => 'Código interno (opcional, único entre serviços)',
                    'unit' => 'Unidade (código em product_units, ex: HR, UN)',
                    'category_id' => 'UUID da categoria de produto',
                    'service_activity_id' => 'UUID da atividade fiscal LC 116',
                    'sale_price' => 'Preço de venda',
                    'cost_price' => 'Preço de custo',
                    'description' => 'Descrição detalhada',
                    'status' => 'active ou inactive',
                ],
                'opcionais_fiscais' => [
                    'iss_rate', 'pis_rate', 'cofins_rate', 'csll_rate', 'ir_rate', 'inss_rate',
                    'accessory_cost', 'other_costs', 'civil_construction',
                ],
                'aliases_lookup' => [
                    'category_name' => 'Resolve para category_id',
                    'service_activity' => 'Descrição ou código LC 116 → service_activity_id',
                    'service_code' => 'Código LC 116 da atividade → service_activity_id',
                ],
            ],
            'lookups' => [
                'product_units' => ProductUnit::query()->where('active', true)->orderBy('code')->get(['code', 'name'])->all(),
                'categories' => ProductCategory::query()->orderBy('name')->get(['id', 'name'])->all(),
                'service_activities' => ServiceActivity::query()->where('active', true)->orderBy('description')->limit(50)->get(['id', 'service_code', 'description'])->all(),
            ],
            'consulta' => [
                'tql_fields' => array_keys(ServiceTqlFields::definitions()),
            ],
            'tools' => [
                'get_service_schema' => 'Schema e lookups',
                'query_services' => 'Contar/listar serviços',
                'lookup_services' => 'Buscar por nome/código → UUID',
                'get_service' => 'Cadastro completo',
                'resolve_service_lookups' => 'Resolver nomes/códigos → IDs',
                'create_service' => 'Cadastrar (confirmação UI)',
                'update_service' => 'Atualizar (confirmação UI)',
                'delete_service' => 'Excluir (confirmação UI)',
                'propose_service_list_filter' => 'Filtrar listagem TQL',
                'query_service_activities' => 'Listar atividades fiscais',
                'lookup_service_activities' => 'Buscar atividade por código/descrição',
                'create_service_activity' => 'Criar atividade fiscal (confirmação UI)',
            ],
            'identificacao' => [
                'service_id' => 'UUID retornado por lookup_services ou create_service',
                'sku' => 'Código único — use lookup antes de criar duplicata',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
