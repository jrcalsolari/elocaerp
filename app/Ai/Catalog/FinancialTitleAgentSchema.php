<?php

namespace App\Ai\Catalog;

final class FinancialTitleAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'financial_titles',
            'modelo' => [
                'tabela' => 'financial_titles',
                'campos' => [
                    'type' => 'receivable|payable (fixado pela tela)',
                    'partner_id' => 'Cliente ou fornecedor (UUID)',
                    'description' => 'Descrição do título',
                    'amount' => 'Valor total (obrigatório)',
                    'due_date' => 'Vencimento YYYY-MM-DD (obrigatório)',
                    'issue_date' => 'Emissão',
                    'payment_method_id' => 'Forma de pagamento prevista',
                    'financial_account_id' => 'Conta financeira (baixa)',
                    'chart_of_account_id' => 'Plano de contas',
                    'cost_center_id' => 'Centro de custo',
                    'status' => 'Situação configurável (open, partial, paid, cancelled…)',
                    'paid_amount' => 'Valor já baixado',
                ],
            ],
            'tools' => [
                'get_financial_title_schema' => 'Este catálogo. Leia antes de responder se ainda não leu nesta conversa.',
                'get_financial_title_summary' => 'Única fonte de valores. Quanto, total, saldo, resumo e ranking. by_partner=true para por cliente.',
                'query_financial_titles' => 'Quais títulos, listar, filtrar. Não somar items: a lista é paginada.',
                'get_financial_title' => 'Um título. Saldo a baixar = remaining_amount.',
                'create_financial_title' => 'Criar título (confirmação UI). Não use para consultar.',
                'update_financial_title' => 'Editar título aberto (confirmação UI). Não use para consultar.',
                'cancel_financial_title' => 'Cancelar título manual (confirmação UI). Não use para consultar.',
                'settle_financial_title' => 'Baixa / confirmar recebimento ou pagamento (confirmação UI). Não use para consultar.',
            ],
            'roteamento' => [
                'quanto em aberto' => 'summary, sem filtro, leia open.total e open.count',
                'quanto vencido' => 'summary, leia overdue.total',
                'vence hoje' => 'summary, leia due_today',
                'a vencer' => 'summary, leia upcoming; ou upcoming_days para os próximos N dias',
                'já recebido ou pago' => 'summary, leia received',
                'resumo por cliente / quem deve mais' => 'summary com by_partner=true; ordene pela resposta (já vem por open_total desc) e cite partner_name e open_total',
                'deste cliente' => 'summary ou query com partner=nome',
                'este mês / esta semana' => 'period=this_month ou this_week, pelo vencimento',
                'quais títulos' => 'query; se truncated=true avise que a lista está parcial e busque o valor na summary',
                'um título' => 'get_financial_title por id ou descrição única',
            ],
            'buckets' => [
                'overdue' => 'Em aberto com vencimento anterior a hoje',
                'due_today' => 'Em aberto com vencimento hoje',
                'upcoming' => 'Em aberto com vencimento depois de hoje',
                'open' => 'Todo o em aberto: overdue + due_today + upcoming. É a resposta de "quanto tenho em aberto"',
                'received' => 'Já baixados (recebidos ou pagos)',
                'total' => 'Todos menos cancelados',
                'by_partner.open_total' => 'Saldo em aberto daquele cliente (amount - paid_amount)',
                'by_partner.aging' => 'Só a parte vencida, em 1_30, 31_60, 61_90 e 90_plus',
            ],
            'regras' => [
                'origem_documento' => 'Títulos de documento comercial não cancelam/estornam por aqui — use o documento.',
                'baixa' => 'Só títulos em aberto ou parcial. payment_method_id é obrigatório. Valor padrão é remaining_amount.',
                'numeros' => 'RN-IA-03: todo valor vem de get_financial_title_summary ou de remaining_amount de um título. Nunca some a listagem nem invente.',
                'direcao' => 'A tela já fixa receber ou pagar. Não misture os dois.',
            ],
        ];
    }
}
