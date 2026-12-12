<?php

namespace App\Ai\Catalog;

final class CostCenterAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'cost_centers',
            'modelo' => [
                'tabela' => 'cost_centers',
                'campos' => [
                    'code' => 'Código curto único (obrigatório, max 20)',
                    'name' => 'Nome descritivo (obrigatório)',
                    'active' => 'Se o centro pode ser usado em lançamentos',
                ],
            ],
            'tools' => [
                'get_cost_center_schema' => 'Este catálogo',
                'query_cost_centers' => 'Listar centros de custo existentes',
                'create_cost_center' => 'Criar (com confirmação na UI)',
                'update_cost_center' => 'Atualizar (com confirmação na UI)',
            ],
            'regras' => [
                'code' => 'Único no tenant — consulte query_cost_centers antes de criar',
                'exclusao' => 'Não há exclusão via IA; inative com active=false',
            ],
        ];
    }
}
