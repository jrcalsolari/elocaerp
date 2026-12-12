<?php

use App\Enums\StockMovementTrack;
use App\Enums\StockMovementType;
use App\Enums\TicketCategory;
use App\Enums\TicketChannel;
use App\Enums\TicketPriority;
use App\Services\Operation\TicketDashboard;

/*
|--------------------------------------------------------------------------
| Camada semântica da GIA (QueryBusinessDataTool)
|--------------------------------------------------------------------------
|
| Conceitos de negócio → tabelas. A IA escolhe entidade, medidas, dimensões,
| filtros por dimensão, segmento e período; o backend monta a consulta
| estruturada (ErpDataQueryCompiler), que aplica allowlist, permissões e
| escopos. Assim a IA não precisa conhecer joins, discriminadores nem códigos
| de status.
|
| Dimensão:
|   column  "alias.coluna" exibida/agrupada
|   joins   joins (formato do compilador) necessários para a coluna
|   where   filtros fixos que acompanham os joins (ex.: role do participante)
|   match   like (texto, padrão) | status (status_definitions) | exact | map
|   values  para match=map: rótulo → valor gravado
|   measure_overrides  medidas que mudam de grão com a dimensão (ex.: produto)
|
| Segmento: filtros nomeados; o valor "{today}" vira a data de hoje.
|
*/

$doc = 'commercial_documents';

$party = fn (string $alias, array $roles, string $label) => [
    'label' => $label,
    'column' => "{$alias}.name",
    'joins' => [
        ['table' => 'commercial_document_parties', 'alias' => "{$alias}_parte", 'left_column' => "{$doc}.id", 'right_column' => "{$alias}_parte.commercial_document_id"],
        ['table' => 'partners', 'alias' => $alias, 'left_column' => "{$alias}_parte.partner_id", 'right_column' => "{$alias}.id"],
    ],
    'where' => [['column' => "{$alias}_parte.role", 'op' => 'in', 'values' => $roles]],
];

$ticketDetailsJoin = ['table' => 'ticket_details', 'alias' => 'detalhe', 'left_column' => "{$doc}.id", 'right_column' => 'detalhe.commercial_document_id', 'kind' => 'left'];

$itemsJoin = ['table' => 'commercial_document_items', 'alias' => 'item', 'left_column' => "{$doc}.id", 'right_column' => 'item.commercial_document_id'];

$commercialDimensions = [
    'numero' => ['label' => 'Número do documento', 'column' => "{$doc}.number", 'match' => 'exact'],
    'cliente' => $party('cliente', ['customer', 'client'], 'Cliente'),
    'vendedor' => $party('vendedor', ['salesperson'], 'Vendedor'),
    'status' => ['label' => 'Status', 'column' => "{$doc}.status", 'match' => 'status'],
    'filial' => [
        'label' => 'Filial',
        'column' => 'filial.name',
        'joins' => [['table' => 'branches', 'alias' => 'filial', 'left_column' => "{$doc}.branch_id", 'right_column' => 'filial.id']],
    ],
    'canal' => [
        'label' => 'Canal de venda',
        'column' => 'canal.name',
        'joins' => [['table' => 'sales_channels', 'alias' => 'canal', 'left_column' => "{$doc}.sales_channel_id", 'right_column' => 'canal.id']],
    ],
    'cidade' => [
        'label' => 'Cidade',
        'column' => 'endereco.city',
        'joins' => [['table' => 'partner_addresses', 'alias' => 'endereco', 'left_column' => "{$doc}.partner_address_id", 'right_column' => 'endereco.id']],
    ],
    'produto' => [
        'label' => 'Produto',
        'column' => 'produto.name',
        'joins' => [
            $itemsJoin,
            ['table' => 'products', 'alias' => 'produto', 'left_column' => 'item.product_id', 'right_column' => 'produto.id'],
        ],
        'measure_overrides' => [
            'valor' => ['fn' => 'sum', 'column' => 'item.total'],
            'itens' => ['fn' => 'sum', 'column' => 'item.quantity'],
        ],
    ],
    'categoria' => [
        'label' => 'Categoria de produto',
        'column' => 'categoria.name',
        'joins' => [
            $itemsJoin,
            ['table' => 'products', 'alias' => 'produto', 'left_column' => 'item.product_id', 'right_column' => 'produto.id'],
            ['table' => 'product_categories', 'alias' => 'categoria', 'left_column' => 'produto.category_id', 'right_column' => 'categoria.id'],
        ],
        'measure_overrides' => [
            'valor' => ['fn' => 'sum', 'column' => 'item.total'],
            'itens' => ['fn' => 'sum', 'column' => 'item.quantity'],
        ],
    ],
];

$commercialMeasures = [
    'quantidade' => ['label' => 'Quantidade de documentos', 'fn' => 'count_distinct', 'column' => "{$doc}.id"],
    'valor' => ['label' => 'Valor total (R$)', 'fn' => 'sum', 'column' => "{$doc}.total"],
    'ticket_medio' => ['label' => 'Valor médio (R$)', 'fn' => 'avg', 'column' => "{$doc}.total"],
    'itens' => ['label' => 'Quantidade de itens', 'fn' => 'sum', 'column' => 'item.quantity', 'joins' => [$itemsJoin]],
];

$commercial = fn (string $type, string $label, array $synonyms, array $extra = []) => array_replace_recursive([
    'label' => $label,
    'synonyms' => $synonyms,
    'table' => $doc,
    'filters' => [['column' => "{$doc}.type", 'op' => '=', 'value' => $type]],
    'date' => "{$doc}.issue_date",
    'status_entity' => $type,
    'measures' => $commercialMeasures,
    'dimensions' => $commercialDimensions,
    'columns' => [
        'data' => ['label' => 'Data de emissão', 'column' => "{$doc}.issue_date"],
        'total' => ['label' => 'Valor total (R$)', 'column' => "{$doc}.total"],
        'prazo' => ['label' => 'Prazo / vencimento', 'column' => "{$doc}.due_at"],
        'inicio' => ['label' => 'Início', 'column' => "{$doc}.start_date"],
        'fim' => ['label' => 'Fim', 'column' => "{$doc}.end_date"],
        'observacoes' => ['label' => 'Observações', 'column' => "{$doc}.notes"],
    ],
    'list' => ['numero', 'data', 'cliente', 'status', 'total'],
    'segments' => [
        'cancelados' => ['label' => 'Cancelados', 'filters' => [['column' => "{$doc}.status", 'op' => '=', 'value' => 'cancelled']]],
        'nao_cancelados' => ['label' => 'Exceto cancelados', 'filters' => [['column' => "{$doc}.status", 'op' => '!=', 'value' => 'cancelled']]],
    ],
], $extra);

$titleDimensions = fn (string $partnerLabel) => [
    'parceiro' => [
        'label' => $partnerLabel,
        'column' => 'parceiro.name',
        'joins' => [['table' => 'partners', 'alias' => 'parceiro', 'left_column' => 'financial_titles.partner_id', 'right_column' => 'parceiro.id']],
    ],
    'status' => ['label' => 'Status', 'column' => 'financial_titles.status', 'match' => 'status'],
    'plano_contas' => [
        'label' => 'Plano de contas',
        'column' => 'plano.name',
        'joins' => [['table' => 'chart_of_accounts', 'alias' => 'plano', 'left_column' => 'financial_titles.chart_of_account_id', 'right_column' => 'plano.id']],
    ],
    'centro_custo' => [
        'label' => 'Centro de custo',
        'column' => 'centro.name',
        'joins' => [['table' => 'cost_centers', 'alias' => 'centro', 'left_column' => 'financial_titles.cost_center_id', 'right_column' => 'centro.id']],
    ],
    'forma_pagamento' => [
        'label' => 'Forma de pagamento',
        'column' => 'forma.name',
        'joins' => [['table' => 'payment_methods', 'alias' => 'forma', 'left_column' => 'financial_titles.payment_method_id', 'right_column' => 'forma.id']],
    ],
];

$title = fn (string $type, string $label, array $synonyms, string $partnerLabel) => [
    'label' => $label,
    'synonyms' => $synonyms,
    'table' => 'financial_titles',
    'filters' => [['column' => 'financial_titles.type', 'op' => '=', 'value' => $type]],
    'date' => 'financial_titles.due_date',
    'dates' => [
        'vencimento' => 'financial_titles.due_date',
        'emissao' => 'financial_titles.issue_date',
        'competencia' => 'financial_titles.competence_date',
    ],
    'status_entity' => 'financial_title',
    'measures' => [
        'saldo' => ['label' => 'Saldo em aberto (valor menos o já pago, R$) — use para "quanto tenho a receber/pagar", "em aberto", "vencido"', 'fn' => 'sum', 'column' => 'financial_titles.amount', 'minus' => 'financial_titles.paid_amount'],
        'quantidade' => ['label' => 'Quantidade de títulos', 'fn' => 'count_distinct', 'column' => 'financial_titles.id'],
        'valor' => ['label' => 'Valor original dos títulos (R$)', 'fn' => 'sum', 'column' => 'financial_titles.amount'],
        'pago' => ['label' => 'Valor pago (R$)', 'fn' => 'sum', 'column' => 'financial_titles.paid_amount'],
    ],
    'dimensions' => $titleDimensions($partnerLabel),
    'columns' => [
        'descricao' => ['label' => 'Descrição', 'column' => 'financial_titles.description'],
        'vencimento' => ['label' => 'Vencimento', 'column' => 'financial_titles.due_date'],
        'emissao' => ['label' => 'Emissão', 'column' => 'financial_titles.issue_date'],
        'valor' => ['label' => 'Valor (R$)', 'column' => 'financial_titles.amount'],
        'pago' => ['label' => 'Pago (R$)', 'column' => 'financial_titles.paid_amount'],
        'parcela' => ['label' => 'Parcela', 'column' => 'financial_titles.installment'],
    ],
    'list' => ['descricao', 'parceiro', 'vencimento', 'valor', 'pago', 'status'],
    'segments' => [
        'em_aberto' => ['label' => 'Em aberto (aberto ou parcial)', 'filters' => [['column' => 'financial_titles.status', 'op' => 'in', 'values' => ['open', 'partial']]]],
        'vencidos' => ['label' => 'Vencidos e não pagos', 'filters' => [
            ['column' => 'financial_titles.status', 'op' => 'in', 'values' => ['open', 'partial']],
            ['column' => 'financial_titles.due_date', 'op' => '<', 'value' => '{today}'],
        ]],
        'a_vencer' => ['label' => 'A vencer (não pagos, vencimento hoje ou depois)', 'filters' => [
            ['column' => 'financial_titles.status', 'op' => 'in', 'values' => ['open', 'partial']],
            ['column' => 'financial_titles.due_date', 'op' => '>=', 'value' => '{today}'],
        ]],
        'pagos' => ['label' => 'Pagos', 'filters' => [['column' => 'financial_titles.status', 'op' => '=', 'value' => 'paid']]],
    ],
];

$partnerDimensions = [
    'nome' => ['label' => 'Nome', 'column' => 'partners.name'],
    'documento' => ['label' => 'CPF/CNPJ', 'column' => 'partners.document_digits', 'match' => 'exact'],
    'status' => ['label' => 'Status', 'column' => 'partners.status', 'match' => 'status'],
    'tipo' => ['label' => 'Tipo de pessoa', 'column' => 'partners.type', 'match' => 'map', 'values' => ['pessoa física' => 'pf', 'pf' => 'pf', 'física' => 'pf', 'pessoa jurídica' => 'pj', 'pj' => 'pj', 'jurídica' => 'pj', 'empresa' => 'pj']],
    'cidade' => [
        'label' => 'Cidade',
        'column' => 'endereco.city',
        'joins' => [['table' => 'partner_addresses', 'alias' => 'endereco', 'left_column' => 'partners.id', 'right_column' => 'endereco.partner_id']],
        'where' => [['column' => 'endereco.is_primary', 'op' => '=', 'value' => 1]],
    ],
    'estado' => [
        'label' => 'Estado (UF)',
        'column' => 'endereco.state',
        'match' => 'exact',
        'joins' => [['table' => 'partner_addresses', 'alias' => 'endereco', 'left_column' => 'partners.id', 'right_column' => 'endereco.partner_id']],
        'where' => [['column' => 'endereco.is_primary', 'op' => '=', 'value' => 1]],
    ],
    'origem' => [
        'label' => 'Origem',
        'column' => 'origem.name',
        'joins' => [['table' => 'partner_origins', 'alias' => 'origem', 'left_column' => 'partners.partner_origin_id', 'right_column' => 'origem.id']],
    ],
    'classificacao' => [
        'label' => 'Classificação',
        'column' => 'classificacao.name',
        'joins' => [['table' => 'partner_classifications', 'alias' => 'classificacao', 'left_column' => 'partners.partner_classification_id', 'right_column' => 'classificacao.id']],
    ],
];

$partner = fn (string $flag, string $label, array $synonyms) => [
    'label' => $label,
    'synonyms' => $synonyms,
    'table' => 'partners',
    'filters' => [['column' => "partners.{$flag}", 'op' => '=', 'value' => 1]],
    'date' => 'partners.created_at',
    'status_entity' => 'partner',
    'measures' => [
        'quantidade' => ['label' => 'Quantidade', 'fn' => 'count_distinct', 'column' => 'partners.id'],
        'limite_credito' => ['label' => 'Limite de crédito (R$)', 'fn' => 'sum', 'column' => 'partners.credit_limit'],
    ],
    'dimensions' => $partnerDimensions,
    'columns' => [
        'documento_formatado' => ['label' => 'CPF/CNPJ', 'column' => 'partners.document'],
        'email' => ['label' => 'E-mail', 'column' => 'partners.email'],
        'telefone' => ['label' => 'Telefone', 'column' => 'partners.phone'],
        'whatsapp' => ['label' => 'WhatsApp', 'column' => 'partners.whatsapp'],
        'razao_social' => ['label' => 'Razão social', 'column' => 'partners.legal_name'],
        'limite_credito' => ['label' => 'Limite de crédito (R$)', 'column' => 'partners.credit_limit'],
        'cadastrado_em' => ['label' => 'Cadastrado em', 'column' => 'partners.created_at'],
    ],
    'list' => ['nome', 'documento_formatado', 'telefone', 'email', 'status'],
    'segments' => [
        'ativos' => ['label' => 'Ativos', 'filters' => [['column' => 'partners.status', 'op' => '=', 'value' => 'active']]],
    ],
];

return [

    'entities' => [
        'chamados' => $commercial('ticket', 'Chamados (atendimento)', ['chamado', 'ticket', 'atendimento', 'suporte'], [
            'dimensions' => [
                'prioridade' => ['label' => 'Prioridade', 'column' => 'detalhe.priority', 'match' => 'enum', 'enum' => TicketPriority::class, 'joins' => [$ticketDetailsJoin]],
                'categoria_chamado' => ['label' => 'Categoria do chamado', 'column' => 'detalhe.category', 'match' => 'enum', 'enum' => TicketCategory::class, 'joins' => [$ticketDetailsJoin]],
                'canal_atendimento' => ['label' => 'Canal de atendimento', 'column' => 'detalhe.channel', 'match' => 'enum', 'enum' => TicketChannel::class, 'joins' => [$ticketDetailsJoin]],
                'solicitante' => ['label' => 'Solicitante', 'column' => 'detalhe.requester_name', 'joins' => [$ticketDetailsJoin]],
            ],
            'columns' => [
                'prazo_primeira_resposta' => ['label' => 'Prazo da 1ª resposta', 'column' => 'detalhe.first_response_due_at', 'joins' => [$ticketDetailsJoin]],
                'prazo_resolucao' => ['label' => 'Prazo de resolução (SLA)', 'column' => 'detalhe.resolution_due_at', 'joins' => [$ticketDetailsJoin]],
                'resolvido_em' => ['label' => 'Resolvido em', 'column' => 'detalhe.resolved_at', 'joins' => [$ticketDetailsJoin]],
                'reaberturas' => ['label' => 'Reaberturas', 'column' => 'detalhe.reopen_count', 'joins' => [$ticketDetailsJoin]],
            ],
            'list' => ['numero', 'data', 'cliente', 'status', 'prioridade'],
            'segments' => [
                'sla_violado' => ['label' => 'SLA violado (prazo estourado, mesmo cálculo da tela de chamados)', 'ids' => [TicketDashboard::class, 'slaTicketIds', 'breached'], 'column' => "{$doc}.id"],
                'sla_em_risco' => ['label' => 'SLA em risco (perto do limite)', 'ids' => [TicketDashboard::class, 'slaTicketIds', 'at_risk'], 'column' => "{$doc}.id"],
                'ativos' => ['label' => 'Ativos (não encerrados nem cancelados)', 'filters' => [['column' => "{$doc}.status", 'op' => 'not_in', 'values' => ['closed', 'cancelled']]]],
                'nao_resolvidos' => ['label' => 'Não resolvidos (exclui resolvidos, encerrados e cancelados)', 'filters' => [['column' => "{$doc}.status", 'op' => 'not_in', 'values' => ['resolved', 'closed', 'cancelled']]]],
            ],
        ]),
        'vendas' => $commercial('sale', 'Vendas', ['venda', 'faturamento de vendas', 'pedido de venda']),
        'locacoes' => $commercial('rental', 'Locações (contratos de locação)', ['locação', 'contrato', 'aluguel']),
        'orcamentos' => $commercial('quotation', 'Orçamentos', ['orçamento', 'cotação de venda']),
        'propostas' => $commercial('proposal', 'Propostas', ['proposta']),
        'ordens_servico' => $commercial('service_order', 'Ordens de serviço', ['O.S.', 'OS', 'ordem de serviço']),
        'pedidos_compra' => $commercial('purchase_order', 'Pedidos de compra', ['compra', 'pedido de compra'], [
            'dimensions' => ['fornecedor' => $party('fornecedor', ['supplier'], 'Fornecedor')],
        ]),
        'cotacoes_compra' => $commercial('purchase_quote', 'Cotações de compra', ['cotação de compra'], [
            'dimensions' => ['fornecedor' => $party('fornecedor', ['supplier'], 'Fornecedor')],
        ]),
        'devolucoes_venda' => $commercial('sale_return', 'Devoluções de venda', ['devolução']),

        'contas_receber' => $title('receivable', 'Contas a receber (títulos)', ['a receber', 'recebível', 'inadimplência', 'cobrança'], 'Cliente'),
        'contas_pagar' => $title('payable', 'Contas a pagar (títulos)', ['a pagar', 'despesa', 'boleto a pagar'], 'Fornecedor'),

        'recebimentos' => [
            'label' => 'Recebimentos (baixas de contas a receber)',
            'synonyms' => ['recebido', 'entrada de caixa', 'baixa'],
            'table' => 'financial_settlements',
            'columns' => [
                'data' => ['label' => 'Data da baixa', 'column' => 'financial_settlements.settled_at'],
                'valor' => ['label' => 'Valor (R$)', 'column' => 'financial_settlements.amount'],
                'titulo' => ['label' => 'Título', 'column' => 'titulo.description'],
            ],
            'list' => ['data', 'parceiro', 'titulo', 'forma_pagamento', 'valor'],
            'joins' => [['table' => 'financial_titles', 'alias' => 'titulo', 'left_column' => 'financial_settlements.financial_title_id', 'right_column' => 'titulo.id']],
            'filters' => [['column' => 'titulo.type', 'op' => '=', 'value' => 'receivable']],
            'date' => 'financial_settlements.settled_at',
            'measures' => [
                'quantidade' => ['label' => 'Quantidade de baixas', 'fn' => 'count_distinct', 'column' => 'financial_settlements.id'],
                'valor' => ['label' => 'Valor recebido (R$)', 'fn' => 'sum', 'column' => 'financial_settlements.amount'],
            ],
            'dimensions' => [
                'parceiro' => [
                    'label' => 'Cliente',
                    'column' => 'parceiro.name',
                    'joins' => [['table' => 'partners', 'alias' => 'parceiro', 'left_column' => 'titulo.partner_id', 'right_column' => 'parceiro.id']],
                ],
                'forma_pagamento' => [
                    'label' => 'Forma de pagamento',
                    'column' => 'forma.name',
                    'joins' => [['table' => 'payment_methods', 'alias' => 'forma', 'left_column' => 'financial_settlements.payment_method_id', 'right_column' => 'forma.id']],
                ],
                'conta' => [
                    'label' => 'Conta financeira',
                    'column' => 'conta.name',
                    'joins' => [['table' => 'financial_accounts', 'alias' => 'conta', 'left_column' => 'financial_settlements.financial_account_id', 'right_column' => 'conta.id']],
                ],
            ],
        ],

        'clientes' => $partner('is_client', 'Clientes (cadastro)', ['cliente', 'carteira de clientes']),
        'fornecedores' => $partner('is_supplier', 'Fornecedores (cadastro)', ['fornecedor']),
        'leads' => $partner('is_lead', 'Leads', ['lead', 'prospect']),

        'produtos' => [
            'label' => 'Produtos e serviços (cadastro)',
            'synonyms' => ['produto', 'serviço', 'item', 'catálogo'],
            'table' => 'products',
            'columns' => [
                'sku' => ['label' => 'SKU', 'column' => 'products.sku'],
                'preco_venda' => ['label' => 'Preço de venda (R$)', 'column' => 'products.sale_price'],
                'preco_custo' => ['label' => 'Preço de custo (R$)', 'column' => 'products.cost_price'],
                'unidade' => ['label' => 'Unidade', 'column' => 'products.unit'],
                'estoque_minimo' => ['label' => 'Estoque mínimo', 'column' => 'products.stock_min'],
            ],
            'list' => ['sku', 'nome', 'categoria', 'tipo', 'preco_venda', 'status'],
            'date' => 'products.created_at',
            'status_entity' => 'product',
            'measures' => [
                'quantidade' => ['label' => 'Quantidade de produtos', 'fn' => 'count_distinct', 'column' => 'products.id'],
                'preco_medio' => ['label' => 'Preço de venda médio (R$)', 'fn' => 'avg', 'column' => 'products.sale_price'],
            ],
            'dimensions' => [
                'nome' => ['label' => 'Nome', 'column' => 'products.name'],
                'categoria' => [
                    'label' => 'Categoria',
                    'column' => 'categoria.name',
                    'joins' => [['table' => 'product_categories', 'alias' => 'categoria', 'left_column' => 'products.category_id', 'right_column' => 'categoria.id']],
                ],
                'tipo' => ['label' => 'Produto ou serviço', 'column' => 'products.is_service', 'match' => 'map', 'values' => ['serviço' => 1, 'servico' => 1, 'produto' => 0], 'labels' => [1 => 'Serviço', 0 => 'Produto']],
                'status' => ['label' => 'Status', 'column' => 'products.status', 'match' => 'status'],
            ],
        ],

        'estoque' => [
            'label' => 'Saldo de estoque',
            'synonyms' => ['saldo', 'estoque disponível', 'inventário'],
            'table' => 'stock_balances',
            'columns' => [
                'quantidade' => ['label' => 'Quantidade', 'column' => 'stock_balances.quantity'],
                'reservado' => ['label' => 'Reservado', 'column' => 'stock_balances.reserved_quantity'],
            ],
            'list' => ['produto', 'deposito', 'quantidade', 'reservado'],
            'measures' => [
                'quantidade' => ['label' => 'Quantidade em estoque', 'fn' => 'sum', 'column' => 'stock_balances.quantity'],
                'reservado' => ['label' => 'Quantidade reservada', 'fn' => 'sum', 'column' => 'stock_balances.reserved_quantity'],
            ],
            'dimensions' => [
                'produto' => [
                    'label' => 'Produto',
                    'column' => 'produto.name',
                    'joins' => [['table' => 'products', 'alias' => 'produto', 'left_column' => 'stock_balances.product_id', 'right_column' => 'produto.id']],
                ],
                'deposito' => [
                    'label' => 'Depósito',
                    'column' => 'deposito.name',
                    'joins' => [['table' => 'warehouses', 'alias' => 'deposito', 'left_column' => 'stock_balances.warehouse_id', 'right_column' => 'deposito.id']],
                ],
                'categoria' => [
                    'label' => 'Categoria',
                    'column' => 'categoria.name',
                    'joins' => [
                        ['table' => 'products', 'alias' => 'produto', 'left_column' => 'stock_balances.product_id', 'right_column' => 'produto.id'],
                        ['table' => 'product_categories', 'alias' => 'categoria', 'left_column' => 'produto.category_id', 'right_column' => 'categoria.id'],
                    ],
                ],
            ],
        ],

        'movimentacoes_estoque' => [
            'label' => 'Movimentações de estoque (entradas, saídas, ajustes, transferências)',
            'synonyms' => ['movimentação', 'entrada de estoque', 'saída de estoque', 'ajuste de estoque', 'transferência'],
            'table' => 'stock_movements',
            'date' => 'stock_movements.created_at',
            'columns' => [
                'data' => ['label' => 'Data', 'column' => 'stock_movements.created_at'],
                'quantidade' => ['label' => 'Quantidade', 'column' => 'stock_movements.quantity'],
                'saldo_apos' => ['label' => 'Saldo após', 'column' => 'stock_movements.balance_after'],
                'observacao' => ['label' => 'Observação', 'column' => 'stock_movements.notes'],
            ],
            'list' => ['data', 'tipo', 'produto', 'deposito', 'quantidade', 'saldo_apos'],
            'measures' => [
                'quantidade' => ['label' => 'Quantidade de movimentações', 'fn' => 'count_distinct', 'column' => 'stock_movements.id'],
                'unidades' => ['label' => 'Unidades movimentadas', 'fn' => 'sum', 'column' => 'stock_movements.quantity'],
            ],
            'dimensions' => [
                'tipo' => ['label' => 'Tipo de movimentação', 'column' => 'stock_movements.type', 'match' => 'enum', 'enum' => StockMovementType::class],
                'trilha' => ['label' => 'Venda ou locação', 'column' => 'stock_movements.track', 'match' => 'enum', 'enum' => StockMovementTrack::class],
                'produto' => [
                    'label' => 'Produto',
                    'column' => 'produto.name',
                    'joins' => [['table' => 'products', 'alias' => 'produto', 'left_column' => 'stock_movements.product_id', 'right_column' => 'produto.id']],
                ],
                'deposito' => [
                    'label' => 'Depósito',
                    'column' => 'deposito.name',
                    'joins' => [['table' => 'warehouses', 'alias' => 'deposito', 'left_column' => 'stock_movements.warehouse_id', 'right_column' => 'deposito.id']],
                ],
            ],
        ],

        'equipamentos' => [
            'label' => 'Equipamentos / bens patrimoniais (frota de locação)',
            'synonyms' => ['equipamento', 'patrimônio', 'frota', 'ativo', 'bem'],
            'table' => 'assets',
            'columns' => [
                'patrimonio' => ['label' => 'Nº patrimônio', 'column' => 'assets.asset_tag'],
                'serie' => ['label' => 'Nº de série', 'column' => 'assets.serial_number'],
                'modelo' => ['label' => 'Modelo', 'column' => 'assets.model'],
                'fabricante' => ['label' => 'Fabricante', 'column' => 'assets.manufacturer'],
                'valor_compra' => ['label' => 'Valor de compra (R$)', 'column' => 'assets.purchase_value'],
                'comprado_em' => ['label' => 'Comprado em', 'column' => 'assets.purchased_at'],
            ],
            'list' => ['patrimonio', 'serie', 'produto', 'status', 'deposito'],
            'date' => 'assets.purchased_at',
            'status_entity' => 'asset',
            'measures' => [
                'quantidade' => ['label' => 'Quantidade de equipamentos', 'fn' => 'count_distinct', 'column' => 'assets.id'],
                'valor_compra' => ['label' => 'Valor de compra (R$)', 'fn' => 'sum', 'column' => 'assets.purchase_value'],
            ],
            'dimensions' => [
                'status' => ['label' => 'Situação', 'column' => 'assets.status', 'match' => 'status'],
                'produto' => [
                    'label' => 'Produto',
                    'column' => 'produto.name',
                    'joins' => [['table' => 'products', 'alias' => 'produto', 'left_column' => 'assets.product_id', 'right_column' => 'produto.id']],
                ],
                'filial' => [
                    'label' => 'Filial',
                    'column' => 'filial.name',
                    'joins' => [['table' => 'branches', 'alias' => 'filial', 'left_column' => 'assets.branch_id', 'right_column' => 'filial.id']],
                ],
                'deposito' => [
                    'label' => 'Depósito',
                    'column' => 'deposito.name',
                    'joins' => [['table' => 'warehouses', 'alias' => 'deposito', 'left_column' => 'assets.warehouse_id', 'right_column' => 'deposito.id']],
                ],
            ],
        ],

        'visitas' => [
            'label' => 'Visitas de campo (field service)',
            'synonyms' => ['visita', 'atendimento externo', 'técnico em campo'],
            'table' => 'field_visits',
            'columns' => [
                'agendada_para' => ['label' => 'Agendada para', 'column' => 'field_visits.scheduled_at'],
                'km' => ['label' => 'Km rodados', 'column' => 'field_visits.traveled_km'],
                'observacao_impedimento' => ['label' => 'Motivo do impedimento', 'column' => 'field_visits.impediment_notes'],
            ],
            'list' => ['agendada_para', 'tecnico', 'tipo_atividade', 'status', 'cidade'],
            'date' => 'field_visits.scheduled_at',
            'status_entity' => 'field_visit',
            'measures' => [
                'quantidade' => ['label' => 'Quantidade de visitas', 'fn' => 'count_distinct', 'column' => 'field_visits.id'],
                'km' => ['label' => 'Km rodados', 'fn' => 'sum', 'column' => 'field_visits.traveled_km'],
            ],
            'dimensions' => [
                'tecnico' => [
                    'label' => 'Técnico',
                    'column' => 'tecnico.name',
                    'joins' => [
                        ['table' => 'field_technicians', 'alias' => 'tecnico_cadastro', 'left_column' => 'field_visits.responsible_technician_id', 'right_column' => 'tecnico_cadastro.id'],
                        ['table' => 'partners', 'alias' => 'tecnico', 'left_column' => 'tecnico_cadastro.partner_id', 'right_column' => 'tecnico.id'],
                    ],
                ],
                'status' => ['label' => 'Status', 'column' => 'field_visits.status', 'match' => 'status'],
                'tipo_atividade' => [
                    'label' => 'Tipo de atividade',
                    'column' => 'atividade.name',
                    'joins' => [['table' => 'field_activity_types', 'alias' => 'atividade', 'left_column' => 'field_visits.field_activity_type_id', 'right_column' => 'atividade.id']],
                ],
                'cidade' => [
                    'label' => 'Cidade',
                    'column' => 'endereco.city',
                    'joins' => [['table' => 'partner_addresses', 'alias' => 'endereco', 'left_column' => 'field_visits.partner_address_id', 'right_column' => 'endereco.id']],
                ],
            ],
        ],
    ],

    /*
    | Dimensões de tempo, disponíveis em toda entidade com `date`.
    */
    'time_dimensions' => [
        'dia' => 'day',
        'semana' => 'week',
        'mes' => 'month',
        'ano' => 'year',
    ],

];
