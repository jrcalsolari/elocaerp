<?php

namespace App\Ai\Catalog;

final class PdvRegisterAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'pdv_registers',
            'modelo' => [
                'tabela' => 'pdv_registers',
                'campos' => [
                    'name' => 'Nome do caixa (obrigatório, único por filial)',
                    'code' => 'Código opcional (max 30)',
                    'branch_id' => 'Filial — informe branch_name ou branch_id',
                    'financial_account_id' => 'Conta caixa — informe financial_account_name ou financial_account_id',
                    'active' => 'Ativo (padrão true)',
                ],
            ],
            'tools' => [
                'get_pdv_register_schema' => 'Este catálogo',
                'query_pdv_registers' => 'Listar caixas',
                'create_pdv_register' => 'Criar (com confirmação na UI)',
                'update_pdv_register' => 'Atualizar (com confirmação na UI)',
                'delete_pdv_register' => 'Excluir (confirmação UI; bloqueia se turno aberto)',
            ],
        ];
    }
}
