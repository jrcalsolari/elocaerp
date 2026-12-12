<?php

namespace App\Ai\Support;

/**
 * Textos reutilizáveis para descrição de parâmetros das tools do assistente de voz.
 * Mantém consistência sem hardcodar regras de negócio no prompt do agente.
 */
final class CockpitToolDocs
{
    public const DATE_FROM = 'Data inicial do período (YYYY-MM-DD). Obtenha com ResolveRelativeDateTool a partir de expressões como "últimos 60 dias", "mês passado" ou "desde a primeira venda". Nunca invente a data.';

    public const DATE_TO = 'Data final do período (YYYY-MM-DD), inclusive. Obtenha com ResolveRelativeDateTool. Nunca invente a data.';

    public const RELATIVE_PHRASE = 'Expressão de período em português ou inglês. Ex.: hoje, ontem, esta semana, mês passado, este ano, últimos 60 dias, todo o histórico, desde a primeira venda. Se falhar, a tool retorna supported_phrases.';

    public const TAB_IDS = 'Identificador interno da área/módulo do ERP. Valores: geral, comercial, vendas, locacoes, financeiro, os, operacao, estoque, compras, fiscal, atendimentos. '
        .'Use conforme o assunto da pergunta (ex.: vendas → vendas, contas a receber → financeiro, chamados → atendimentos).';

    public const COMMERCIAL_DOC_TYPE = 'Tipo do documento comercial: quotation (orçamento), proposal (proposta), negotiation (negociação), rental (locação), sale (venda), sale_return (devolução), service_order (O.S.), ticket (chamado), purchase_quote, purchase_order, ou all para todos.';

    public const FINANCIAL_TYPE = 'Tipo de título financeiro: receivable (contas a receber) ou payable (contas a pagar).';

    public const DRILLDOWN_SCOPE = 'Identificador do indicador a detalhar em lista. Consulte ListCockpitDrilldownScopesTool para a lista completa com descrição de cada scope.';

    public const LIMIT_ROWS = 'Quantidade máxima de linhas retornadas. Padrão varia por tool; use valores menores para respostas de voz.';

    public const PARTNER_SEARCH = 'Termo de busca: nome, razão social, nome fantasia, CPF/CNPJ (com ou sem máscara) ou e-mail. Obrigatório. Retorna até 10 parceiros com id (UUID).';

    public const PARTNER_ID = 'UUID do parceiro (campo partners[].id de LookupPartnersTool). Obrigatório em update/delete.';

    public const PRODUCT_SEARCH = 'Busca parcial por nome ou SKU/código do produto. Omita para contar/listar todos conforme filtros booleanos.';

    public const NO_PARAMS = 'Esta tool não recebe parâmetros — basta invocá-la.';
}
