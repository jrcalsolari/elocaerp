<?php

namespace App\Ai\Catalog;

use App\Models\FiscalCfop;
use App\Models\OperationNature;
use App\Models\TaxGroup;
use App\Support\Tql\OperationNatureTqlFields;

final class OperationNatureAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'operation_natures',
            'modelo' => [
                'tabela' => 'operation_natures',
                'campos_essenciais' => [
                    'name' => 'Nome (obrigatório)',
                    'pattern' => 'Padrão: '.implode(', ', array_keys(OperationNature::PATTERN_LABELS)),
                    'direction' => 'Direção: '.implode(', ', array_keys(OperationNature::DIRECTION_LABELS)),
                    'tax_group_id' => 'Grupo tributário (UUID ou tax_group_name)',
                    'cfop_internal' => 'CFOP operação interna',
                    'cfop_interstate' => 'CFOP operação interestadual',
                    'active' => 'Ativo/inativo',
                ],
            ],
            'patterns' => OperationNature::PATTERN_LABELS,
            'directions' => OperationNature::DIRECTION_LABELS,
            'tax_groups' => TaxGroup::query()
                ->where('active', true)
                ->orderBy('name')
                ->limit(15)
                ->get(['id', 'name'])
                ->map(fn (TaxGroup $group) => ['id' => $group->id, 'name' => $group->name])
                ->all(),
            'cfop_sample' => FiscalCfop::query()
                ->where('active', true)
                ->orderBy('code')
                ->limit(10)
                ->get(['code', 'description'])
                ->map(fn (FiscalCfop $cfop) => ['code' => $cfop->code, 'description' => $cfop->description])
                ->all(),
            'consulta' => [
                'tql_fields' => array_keys(OperationNatureTqlFields::definitions()),
            ],
            'tools' => [
                'get_operation_nature_schema' => 'Schema e regras',
                'query_operation_natures' => 'Listar naturezas',
                'lookup_operation_natures' => 'Buscar por nome/padrão/CFOP → UUID',
                'create_operation_nature' => 'Cadastrar (confirmação UI)',
                'update_operation_nature' => 'Atualizar (confirmação UI)',
                'delete_operation_nature' => 'Excluir (confirmação UI)',
                'propose_operation_nature_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'operation_nature_id' => 'UUID retornado por lookup ou create',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
