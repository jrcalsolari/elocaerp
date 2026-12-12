<?php

namespace App\Ai\Catalog;

final class SettlementAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'financial_settlements',
            'tools' => [
                'get_settlement_schema' => 'Este catálogo',
                'query_settlements' => 'Listar baixas',
                'get_settlement' => 'Detalhe de uma baixa',
                'get_settlement_summary' => 'Totais dos cards',
                'settle_financial_title' => 'Baixar título em aberto',
                'reverse_financial_settlement' => 'Estornar baixa (confirmação UI)',
            ],
        ];
    }
}
