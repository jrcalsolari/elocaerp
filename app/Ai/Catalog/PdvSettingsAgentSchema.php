<?php

namespace App\Ai\Catalog;

final class PdvSettingsAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'pdv_settings',
            'modelo' => [
                'campos' => [
                    'default_consumer_partner_id' => 'Cliente padrão — partner_name ou default_consumer_partner_id',
                    'sale_chart_of_account_id' => 'Plano contas vendas — chart_of_account_name ou ID',
                    'sale_return_chart_of_account_id' => 'Plano contas devoluções',
                    'opening_chart_of_account_id' => 'Abertura de caixa',
                    'supply_chart_of_account_id' => 'Reforço de caixa',
                    'withdrawal_chart_of_account_id' => 'Sangria',
                    'surplus_chart_of_account_id' => 'Sobra de caixa',
                    'shortage_chart_of_account_id' => 'Falta de caixa',
                    'closing_chart_of_account_id' => 'Fechamento de caixa',
                    'cost_center_id' => 'Centro de custo — cost_center_name ou ID',
                    'default_sales_channel_id' => 'Canal de venda — sales_channel_name ou ID',
                    'default_scale_id' => 'Balança padrão — scale_name ou ID',
                    'auto_post_opening_to_financial' => 'Lançar abertura no financeiro',
                    'require_salesperson' => 'Exigir vendedor',
                    'require_partner' => 'Exigir cliente',
                    'receipt_footer_text' => 'Texto rodapé do cupom (max 500)',
                ],
                'observacoes' => [
                    'nfce' => 'A emissão de NFC-e no PDV não é configuração do PDV: é por filial (Filiais → área fiscal → "Emitir NFC-e no PDV"). Todos os caixas da filial seguem a filial.',
                ],
            ],
            'tools' => [
                'get_pdv_settings' => 'Schema e valores atuais',
                'update_pdv_settings' => 'Salvar alterações (confirmação UI)',
            ],
        ];
    }
}
