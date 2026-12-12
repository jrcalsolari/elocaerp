<?php

namespace App\Ai\Catalog;

final class ChartOfAccountAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'chart_of_accounts',
            'modelo' => [
                'tabela' => 'chart_of_accounts',
                'campos' => [
                    'code' => 'Código único (obrigatório, max 20)',
                    'name' => 'Nome descritivo (obrigatório)',
                    'type' => 'Tipo: asset, liability, equity, revenue, expense',
                    'dre_group' => 'Grupo DRE (opcional)',
                    'parent_id' => 'UUID da conta pai (opcional)',
                    'parent_code' => 'Alternativa: código da conta pai',
                    'active' => 'Se a conta pode ser usada',
                ],
            ],
            'tools' => [
                'get_chart_of_account_schema' => 'Este catálogo',
                'query_chart_of_accounts' => 'Listar contas existentes',
                'create_chart_of_account' => 'Criar (com confirmação na UI)',
                'update_chart_of_account' => 'Atualizar (com confirmação na UI)',
                'delete_chart_of_account' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'code' => 'Único no tenant — consulte query_chart_of_accounts antes de criar',
                'type' => 'asset=Ativo, liability=Passivo, equity=Patrimônio líquido, revenue=Receita, expense=Despesa',
            ],
        ];
    }
}
