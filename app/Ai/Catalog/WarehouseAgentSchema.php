<?php

namespace App\Ai\Catalog;

use App\Support\Tql\WarehouseTqlFields;

final class WarehouseAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'warehouses',
            'modelo' => [
                'tabela' => 'warehouses',
                'campos_essenciais' => [
                    'branch_id' => 'UUID da filial (obrigatório) — ou branch_name para resolver',
                    'code' => 'Código único do depósito (obrigatório — RN-UNQ-ORG-03)',
                    'name' => 'Nome do depósito (obrigatório)',
                    'active' => 'Ativo (padrão true)',
                    'is_field_backpack' => 'Depósito mochila do colaborador de campo (boolean, padrão false)',
                    'field_technician_id' => 'UUID do colaborador dono da mochila — obrigatório se is_field_backpack=true; um colaborador só pode ter uma mochila',
                ],
                'relacionamento' => 'Depósito pertence a uma filial (branch_id). Mochila de campo vincula field_technician_id.',
            ],
            'consulta' => [
                'tql_fields' => array_keys(WarehouseTqlFields::definitions()),
            ],
            'tools' => [
                'get_warehouse_schema' => 'Schema e regras',
                'query_warehouses' => 'Contar/listar depósitos',
                'lookup_warehouses' => 'Buscar por código/nome → UUID',
                'get_warehouse' => 'Cadastro completo',
                'resolve_warehouse_lookups' => 'Resolver nome da filial → branch_id',
                'create_warehouse' => 'Cadastrar (confirmação UI)',
                'update_warehouse' => 'Atualizar (confirmação UI)',
                'delete_warehouse' => 'Excluir (confirmação UI)',
                'propose_warehouse_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'warehouse_id' => 'UUID retornado por lookup_warehouses ou create_warehouse',
                'code' => 'Código único — use lookup antes de criar duplicata',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
            'regras' => [
                'Antes de CreateWarehouseTool: LookupWarehousesTool(code) — duplicata usa UpdateWarehouseTool.',
                'Se o tenant tem uma única filial ativa, branch_id é inferido automaticamente.',
                'is_field_backpack=true exige field_technician_id; no máximo uma mochila por colaborador.',
                'Não alterar field_technician_id de mochila existente — criar novo depósito se necessário.',
                'Exclusão bloqueada se houver saldo/movimentação/bens vinculados.',
            ],
        ];
    }
}
