<?php

namespace App\Ai\Catalog;

final class FinancialAccountAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'financial_accounts',
            'modelo' => [
                'tabela' => 'financial_accounts',
                'campos' => [
                    'name' => 'Nome único (obrigatório)',
                    'type' => 'bank|cash|investment',
                    'bank_code' => 'Código do banco',
                    'agency' => 'Agência',
                    'agency_digit' => 'Dígito agência',
                    'account_number' => 'Número da conta',
                    'account_digit' => 'Dígito conta',
                    'cnab_enabled' => 'Habilitar CNAB/boletos',
                    'cnab_layout' => '240 ou 400',
                    'wallet' => 'Carteira',
                    'wallet_variation' => 'Variação carteira',
                    'convenio' => 'Convênio',
                    'beneficiary_code' => 'Código beneficiário',
                    'client_code' => 'Código cliente',
                    'transmission_code' => 'Código transmissão',
                    'posto' => 'Posto',
                    'ios' => 'IOS',
                    'next_our_number' => 'Próximo nosso número',
                    'next_remittance_number' => 'Próximo seq. remessa',
                    'active' => 'Se a conta pode ser usada',
                ],
            ],
            'tools' => [
                'get_financial_account_schema' => 'Este catálogo',
                'query_financial_accounts' => 'Listar contas existentes',
                'create_financial_account' => 'Criar (com confirmação na UI)',
                'update_financial_account' => 'Atualizar (com confirmação na UI)',
                'delete_financial_account' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'name' => 'Único no tenant',
            ],
        ];
    }
}
