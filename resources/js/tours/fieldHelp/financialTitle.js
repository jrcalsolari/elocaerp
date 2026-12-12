/** Textos de negócio para campos obrigatórios de título financeiro (tour). */
export default {
    type: 'Conta a receber ou a pagar — define fluxo de caixa e relatórios.',
    description: 'Histórico ou descrição do título — aparece em extratos e conciliação.',
    partner_id: 'Cliente, fornecedor ou parceiro vinculado ao título.',
    commercial_document_id: 'Documento comercial de origem (venda, locação, compra, etc.).',
    cost_center_id: 'Centro de custo para rateio gerencial do lançamento.',
    chart_of_account_id: 'Conta contábil no plano de contas.',
    payment_method_id: 'Forma de pagamento prevista (boleto, PIX, cartão, etc.).',
    amount: 'Valor líquido do título — base para baixa e saldo em aberto.',
    gross_amount: 'Valor bruto antes de retenções e descontos.',
    withholding_amount: 'Total de retenções (ISS, INSS, IRRF, etc.) descontadas na fonte.',
    interest_amount: 'Juros acrescidos ao valor original.',
    discount_amount: 'Descontos concedidos sobre o valor.',
    issue_date: 'Data de emissão ou lançamento do título.',
    due_date: 'Data de vencimento — usada para alertas e fluxo de caixa.',
    competence_date: 'Competência contábil (mês/ano de referência do fato gerador).',
    notes: 'Observações internas sobre o título.',
};
