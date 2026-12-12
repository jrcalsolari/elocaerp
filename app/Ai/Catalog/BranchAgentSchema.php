<?php

namespace App\Ai\Catalog;

use App\Support\Tql\BranchTqlFields;

final class BranchAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'branches',
            'modelo' => [
                'tabela' => 'branches',
                'campos_essenciais' => [
                    'name' => 'Razão social (obrigatório)',
                    'trade_name' => 'Nome fantasia',
                    'document' => 'CNPJ (único quando preenchido — RN-UNQ-ORG-01)',
                    'email' => 'E-mail',
                    'phone' => 'Telefone',
                    'address' => 'Endereço (objeto: street, number, complement, neighborhood, city, state, zip)',
                    'is_main' => 'Matriz (só uma por tenant — RN-UNQ-ORG-02)',
                    'active' => 'Filial ativa (padrão true)',
                ],
                'opcionais_avancados' => [
                    'crt', 'tax_regime', 'state_registration', 'municipal_registration',
                    'cnae', 'ibge_code', 'fiscal_environment', 'rental_iss_policy',
                    'rental_pis_mode', 'rental_billing_mode', 'simples_hybrid', 'simples_factor_r',
                    'settings', 'inf_resp_tec', 'attendance',
                ],
                'fora_do_assistente' => [
                    'certificate_path', 'certificate_password', 'csc', 'csc_id',
                ],
            ],
            'consulta' => [
                'tql_fields' => array_keys(BranchTqlFields::definitions()),
            ],
            'tools' => [
                'get_branch_schema' => 'Schema e regras',
                'query_branches' => 'Contar/listar filiais',
                'lookup_branches' => 'Buscar por nome/CNPJ → UUID',
                'get_branch' => 'Cadastro completo',
                'lookup_cnpj' => 'Consultar CNPJ ReceitaWS',
                'lookup_cep' => 'Consultar CEP ViaCEP',
                'create_branch' => 'Cadastrar (confirmação UI)',
                'update_branch' => 'Atualizar (confirmação UI)',
                'delete_branch' => 'Excluir (confirmação UI)',
                'propose_branch_list_filter' => 'Filtrar listagem TQL',
            ],
            'identificacao' => [
                'branch_id' => 'UUID retornado por lookup_branches ou create_branch',
                'document' => 'CNPJ — use lookup antes de criar duplicata',
            ],
            'confirmacao_ui' => 'Mutações críticas exigem card de confirmação (RN-IA-02).',
            'regras' => [
                'Antes de CreateBranchTool: LookupBranchesTool(documento) — duplicata usa UpdateBranchTool.',
                'Matriz não pode ser excluída.',
                'Endereço da filial é objeto address (não addresses[] de parceiro).',
            ],
        ];
    }
}
