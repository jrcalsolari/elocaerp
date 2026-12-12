<?php

namespace App\Ai\Catalog;

use App\Support\Tql\ContractTemplateTqlFields;

final class ContractTemplateAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'contract_templates',
            'modelo' => [
                'tabela' => 'contract_templates',
                'campos_essenciais' => [
                    'name' => 'Nome (obrigatório, único)',
                    'type' => 'Tipo: rental (locação) ou service (serviço)',
                    'content' => 'Conteúdo HTML/texto do modelo',
                    'active' => 'Ativo/inativo',
                ],
            ],
            'consulta' => [
                'tql_fields' => array_keys(ContractTemplateTqlFields::definitions()),
            ],
            'tools' => [
                'get_contract_template_schema' => 'Schema e regras',
                'query_contract_templates' => 'Listar modelos',
                'create_contract_template' => 'Cadastrar (confirmação UI)',
                'update_contract_template' => 'Atualizar (confirmação UI)',
                'delete_contract_template' => 'Excluir (confirmação UI)',
            ],
            'identificacao' => [
                'contract_template_id' => 'UUID retornado por query ou create',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
        ];
    }
}
