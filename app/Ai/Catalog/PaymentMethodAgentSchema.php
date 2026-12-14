<?php

namespace App\Ai\Catalog;

final class PaymentMethodAgentSchema
{
    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        return [
            'domain' => 'payment_methods',
            'modelo' => [
                'tabela' => 'payment_methods',
                'campos' => [
                    'name' => 'Nome único (obrigatório)',
                    'type' => 'cash|pix|card|bank_slip|transfer|other',
                    'scope' => 'receivable|payable|both',
                    'financial_account_id' => 'UUID da conta financeira vinculada',
                    'financial_account_name' => 'Alternativa: nome da conta financeira existente',
                    'max_installments' => 'Máximo de parcelas (1-120)',
                    'installment_interval_days' => 'Intervalo entre parcelas em dias',
                    'first_installment_offset_days' => 'Dias até 1ª parcela',
                    'bank_fee' => 'Taxa bancária fixa',
                    'operator_fee_percent' => 'Taxa operadora %',
                    'late_fee_percent' => 'Multa por atraso %',
                    'interest_percent' => 'Juros %',
                    'auto_confirm' => 'never|always|receivable|payable',
                    'available_pdv' => 'Disponível no PDV',
                    'generates_bank_slip' => 'Gera boleto',
                    'active' => 'Se a forma pode ser usada',
                ],
            ],
            'tools' => [
                'get_payment_method_schema' => 'Este catálogo',
                'query_payment_methods' => 'Listar formas existentes',
                'create_payment_method' => 'Criar (com confirmação na UI)',
                'update_payment_method' => 'Atualizar (com confirmação na UI)',
                'delete_payment_method' => 'Excluir (confirmação UI)',
            ],
            'regras' => [
                'name' => 'Único no tenant',
                'financial_account' => 'Não cria conta financeira — use QueryFinancialAccountsTool em outro agente ou informe nome existente',
            ],
        ];
    }
}
