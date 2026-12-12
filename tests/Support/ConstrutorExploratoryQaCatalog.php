<?php

/**
 * Catálogo exploratório do Construtor (D/C/K/X + prompts para provisionamento).
 *
 * @return array<string, array{id: string, wave: string, prompt: string, matrix?: string}>
 */
function construtorExploratoryQaCatalog(): array
{
    return [
        // Onda 1 — Dashboards (D01–D18)
        'D01' => ['id' => 'D01', 'wave' => 'S01', 'prompt' => 'dashboard de clientes com métricas e gráficos', 'matrix' => 'T01'],
        'D02' => ['id' => 'D02', 'wave' => 'S01', 'prompt' => 'dashboard de produtos com métricas', 'matrix' => 'T02'],
        'D03' => ['id' => 'D03', 'wave' => 'S01', 'prompt' => 'dashboard de serviços com gráficos', 'matrix' => 'T03'],
        'D04' => ['id' => 'D04', 'wave' => 'S01', 'prompt' => 'dashboard de orçamentos com gráficos', 'matrix' => 'T04'],
        'D05' => ['id' => 'D05', 'wave' => 'S01', 'prompt' => 'dashboard de locações ativas', 'matrix' => 'T05'],
        'D06' => ['id' => 'D06', 'wave' => 'S01', 'prompt' => 'dashboard financeiro a pagar e receber com filtros ano e mês', 'matrix' => 'T06'],
        'D07' => ['id' => 'D07', 'wave' => 'S01', 'prompt' => 'dashboard fluxo de caixa últimos 12 meses', 'matrix' => 'T07'],
        'D08' => ['id' => 'D08', 'wave' => 'S01', 'prompt' => 'dashboard de contratos e locações', 'matrix' => 'T08'],
        'D09' => ['id' => 'D09', 'wave' => 'S01', 'prompt' => 'dashboard de compras', 'matrix' => 'T09'],
        'D10' => ['id' => 'D10', 'wave' => 'S01', 'prompt' => 'dashboard de vendas', 'matrix' => 'T10'],
        'D11' => ['id' => 'D11', 'wave' => 'S01', 'prompt' => 'dashboard ordens de serviço', 'matrix' => 'T11'],
        'D12' => ['id' => 'D12', 'wave' => 'S01', 'prompt' => 'dashboard de chamados tickets', 'matrix' => 'T12'],
        'D13' => ['id' => 'D13', 'wave' => 'S01', 'prompt' => 'dashboard de estoque', 'matrix' => 'T13'],
        'D14' => ['id' => 'D14', 'wave' => 'S01', 'prompt' => 'dashboard fiscal de documentos', 'matrix' => 'T14'],
        'D15' => ['id' => 'D15', 'wave' => 'S01', 'prompt' => 'painel ordens de serviço e visitas de campo', 'matrix' => 'T15'],
        'D16' => ['id' => 'D16', 'wave' => 'S01', 'prompt' => 'dashboard de leads', 'matrix' => 'T23'],
        'D17' => ['id' => 'D17', 'wave' => 'S01', 'prompt' => 'dashboard visitas de campo por técnico', 'matrix' => 'T74'],
        'D18' => ['id' => 'D18', 'wave' => 'S01', 'prompt' => 'dashboard contratos e locações vencendo', 'matrix' => 'T48'],

        // Onda 2 — CRUD / listagens (C01–C22)
        'C01' => ['id' => 'C01', 'wave' => 'S02', 'prompt' => 'cadastro de leads com editar e excluir', 'matrix' => 'T16'],
        'C02' => ['id' => 'C02', 'wave' => 'S02', 'prompt' => 'cadastro de clientes com busca por nome', 'matrix' => 'T17'],
        'C03' => ['id' => 'C03', 'wave' => 'S02', 'prompt' => 'cadastro de fornecedores', 'matrix' => 'T18'],
        'C04' => ['id' => 'C04', 'wave' => 'S02', 'prompt' => 'cadastro de representantes', 'matrix' => 'T28'],
        'C05' => ['id' => 'C05', 'wave' => 'S02', 'prompt' => 'cadastro de funcionários', 'matrix' => 'T29'],
        'C06' => ['id' => 'C06', 'wave' => 'S02', 'prompt' => 'cadastro de transportadoras', 'matrix' => 'T39'],
        'C07' => ['id' => 'C07', 'wave' => 'S02', 'prompt' => 'cadastro de produtos com busca', 'matrix' => 'T22'],
        'C08' => ['id' => 'C08', 'wave' => 'S02', 'prompt' => 'cadastro de serviços', 'matrix' => 'T20'],
        'C09' => ['id' => 'C09', 'wave' => 'S02', 'prompt' => 'cadastro de orçamentos com listagem', 'matrix' => 'T24'],
        'C10' => ['id' => 'C10', 'wave' => 'S02', 'prompt' => 'cadastro de vendas com listagem', 'matrix' => 'T26'],
        'C11' => ['id' => 'C11', 'wave' => 'S02', 'prompt' => 'listagem de pedidos de compra', 'matrix' => 'T25'],
        'C12' => ['id' => 'C12', 'wave' => 'S02', 'prompt' => 'cadastro de ordens de serviço', 'matrix' => 'T75'],
        'C13' => ['id' => 'C13', 'wave' => 'S02', 'prompt' => 'listagem de ordens de serviço somente leitura sem form', 'matrix' => 'T72'],
        'C14' => ['id' => 'C14', 'wave' => 'S02', 'prompt' => 'cadastro de contas a receber', 'matrix' => 'T30'],
        'C15' => ['id' => 'C15', 'wave' => 'S02', 'prompt' => 'cadastro de contas a pagar', 'matrix' => 'T19'],
        'C16' => ['id' => 'C16', 'wave' => 'S02', 'prompt' => 'listagem de baixas financeiras', 'matrix' => 'T42'],
        'C17' => ['id' => 'C17', 'wave' => 'S02', 'prompt' => 'cadastro de reservas operacionais', 'matrix' => 'T33'],
        'C18' => ['id' => 'C18', 'wave' => 'S02', 'prompt' => 'listagem de envios', 'matrix' => 'T34'],
        'C19' => ['id' => 'C19', 'wave' => 'S02', 'prompt' => 'listagem de retornos de locação', 'matrix' => 'T36'],
        'C20' => ['id' => 'C20', 'wave' => 'S02', 'prompt' => 'listagem de vistorias', 'matrix' => 'T35'],
        'C21' => ['id' => 'C21', 'wave' => 'S02', 'prompt' => 'listagem de depósitos', 'matrix' => 'T37-depositos'],
        'C22' => ['id' => 'C22', 'wave' => 'S02', 'prompt' => 'listagem de clientes com paginação', 'matrix' => 'T86'],

        // Onda 3 — Kanban + cross (K01–K05, X01–X06)
        'K01' => ['id' => 'K01', 'wave' => 'S04', 'prompt' => 'kanban de contas a receber', 'matrix' => 'T55'],
        'K02' => ['id' => 'K02', 'wave' => 'S04', 'prompt' => 'kanban contas a pagar por status', 'matrix' => 'T76'],
        'K03' => ['id' => 'K03', 'wave' => 'S04', 'prompt' => 'kanban de chamados por status', 'matrix' => 'T56'],
        'K04' => ['id' => 'K04', 'wave' => 'S04', 'prompt' => 'kanban de orçamentos', 'matrix' => 'T57'],
        'K05' => ['id' => 'K05', 'wave' => 'S04', 'prompt' => 'kanban ordens de serviço por status', 'matrix' => 'T81'],
        'X01' => ['id' => 'X01', 'wave' => 'S04', 'prompt' => 'dashboard vendas e clientes', 'matrix' => 'T43'],
        'X02' => ['id' => 'X02', 'wave' => 'S04', 'prompt' => 'dashboard estoque e depósitos', 'matrix' => 'T44'],
        'X03' => ['id' => 'X03', 'wave' => 'S04', 'prompt' => 'dashboard financeiro e fluxo de caixa', 'matrix' => 'T45'],
        'X04' => ['id' => 'X04', 'wave' => 'S04', 'prompt' => 'dashboard chamados e ordens de serviço', 'matrix' => 'T46'],
        'X05' => ['id' => 'X05', 'wave' => 'S04', 'prompt' => 'dashboard fiscal e faturamento', 'matrix' => 'T47'],
        'X06' => ['id' => 'X06', 'wave' => 'S04', 'prompt' => 'painel de disponibilidade de produtos', 'matrix' => 'T37-disponibilidade'],
    ];
}

/**
 * @return array<string, array{id: string, wave: string, label: string}>
 */
function construtorExploratoryLifecycleCatalog(): array
{
    return [
        'L01' => ['id' => 'L01', 'wave' => 'S07', 'label' => 'Pedido grande → planMarkdown operacional'],
        'L02' => ['id' => 'L02', 'wave' => 'S07', 'label' => 'Confirmação “Pode montar” → preview aplica'],
        'L03' => ['id' => 'L03', 'wave' => 'S07', 'label' => 'Refino de filtros sem erro de interpretação'],
        'L04' => ['id' => 'L04', 'wave' => 'S07', 'label' => 'Remount do mesmo prompt'],
        'L05' => ['id' => 'L05', 'wave' => 'S07', 'label' => 'Publicar → construtorMenu + pages.show'],
        'L06' => ['id' => 'L06', 'wave' => 'S07', 'label' => '403 sem permissão construtor.use'],
        'L07' => ['id' => 'L07', 'wave' => 'S07', 'label' => 'openTab Cockpit'],
        'L08' => ['id' => 'L08', 'wave' => 'S07', 'label' => 'construtorOpenUrl seguro'],
        'L09' => ['id' => 'L09', 'wave' => 'S07', 'label' => 'Pedido impossível / domínio inventado'],
        'L10' => ['id' => 'L10', 'wave' => 'S07', 'label' => 'Conexão externa ausente sem impossible total'],
    ];
}

/**
 * @return array<string, array{id: string, wave: string, label: string, anchor: string}>
 */
function construtorExploratorySchemaCatalog(): array
{
    return [
        'E01' => ['id' => 'E01', 'wave' => 'S05', 'label' => 'CRUD ext tipos string/date/decimal/boolean/text', 'anchor' => 'T49'],
        'E02' => ['id' => 'E02', 'wave' => 'S05', 'label' => 'FK partners + SearchSelect', 'anchor' => 'T51'],
        'E03' => ['id' => 'E03', 'wave' => 'S05', 'label' => 'FK products', 'anchor' => 'E03-products'],
        'E04' => ['id' => 'E04', 'wave' => 'S05', 'label' => 'FK users', 'anchor' => 'E04-users'],
        'E05' => ['id' => 'E05', 'wave' => 'S05', 'label' => 'FK warehouses', 'anchor' => 'E05-warehouses'],
        'E06' => ['id' => 'E06', 'wave' => 'S05', 'label' => 'FK financial_titles (kanban placement)', 'anchor' => 'T84'],
        'E07' => ['id' => 'E07', 'wave' => 'S05', 'label' => 'alter_table add_columns', 'anchor' => 'E07-alter'],
        'E08' => ['id' => 'E08', 'wave' => 'S05', 'label' => 'Kanban 100% ext', 'anchor' => 'T52'],
        'E09' => ['id' => 'E09', 'wave' => 'S05', 'label' => 'Kanban ERP+ext (receber)', 'anchor' => 'K01/T55'],
        'E10' => ['id' => 'E10', 'wave' => 'S05', 'label' => 'Duas tabelas ext pai/filho', 'anchor' => 'T52'],
        'E11' => ['id' => 'E11', 'wave' => 'S05', 'label' => 'Tipos json/uuid/datetime', 'anchor' => 'E11-types'],
        'E12' => ['id' => 'E12', 'wave' => 'S05', 'label' => 'Exclusão página → cleanup ext', 'anchor' => 'T84'],
    ];
}

/**
 * Cenários ext com TSX provisionado (ExtBrowserQaProvisioner) — regressão browser/preview.
 *
 * @return array<string, array{id: string, wave: string, label: string}>
 */
function construtorExploratoryExtBrowserQaCatalog(): array
{
    $catalog = construtorExploratorySchemaCatalog();

    return collect($catalog)->mapWithKeys(function (array $row) {
        return [
            $row['id'] => [
                'id' => $row['id'],
                'wave' => $row['wave'],
                'label' => $row['label'],
            ],
        ];
    })->all();
}
