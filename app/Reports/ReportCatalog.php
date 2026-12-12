<?php

namespace App\Reports;

use App\Support\Onboarding\CompanyModuleCatalog;
use App\Support\Onboarding\CompanyModules;

class ReportCatalog
{
    /** @var array<string, ReportDefinition>|null */
    private static ?array $index = null;

    /**
     * @return array<int, ReportDefinition>
     */
    public static function all(): array
    {
        return array_values(self::indexed());
    }

    /**
     * @return array<string, ReportDefinition>
     */
    public static function indexed(): array
    {
        if (self::$index !== null) {
            return self::$index;
        }

        $definitions = array_merge(
            self::cadastros(),
            self::vendas(),
            self::os(),
            self::campo(),
            self::estoque(),
            self::financeiro(),
            self::contratos(),
            self::fiscal(),
            self::atendimentos(),
            self::logs(),
        );

        self::$index = collect($definitions)
            ->keyBy(fn (ReportDefinition $definition) => $definition->id)
            ->all();

        return self::$index;
    }

    public static function find(string $id): ?ReportDefinition
    {
        if ($id === 'os.visitas_campo') {
            $id = 'campo.visitas';
        }

        return self::indexed()[$id] ?? null;
    }

    public static function findOrFail(string $id): ReportDefinition
    {
        $definition = self::find($id);

        abort_if($definition === null, 404, 'Relatório não encontrado.');

        return $definition;
    }

    /**
     * @return array<int, ReportDefinition>
     */
    public static function forHub(string $hub): array
    {
        return array_values(array_filter(
            self::all(),
            fn (ReportDefinition $definition) => $definition->hub === $hub,
        ));
    }

    /**
     * @return array<int, string>
     */
    public static function hubKeys(): array
    {
        return ['cadastros', 'financeiro', 'contratos', 'vendas', 'os', 'campo', 'estoque', 'fiscal', 'atendimentos', 'logs'];
    }

    /**
     * Hub → módulos da empresa que o justificam (basta um). Ausente = sempre visível (cadastros, logs).
     *
     * @var array<string, list<string>>
     */
    public const HUB_MODULES = [
        'financeiro' => [CompanyModuleCatalog::MODULE_FINANCIAL],
        'contratos' => [CompanyModuleCatalog::MODULE_RENTALS],
        'vendas' => [CompanyModuleCatalog::MODULE_SALES],
        'os' => [CompanyModuleCatalog::MODULE_SERVICE_ORDERS],
        'campo' => [CompanyModuleCatalog::MODULE_FIELD],
        'estoque' => [CompanyModuleCatalog::MODULE_STOCK],
        'fiscal' => [CompanyModuleCatalog::MODULE_NFE, CompanyModuleCatalog::MODULE_NFCE, CompanyModuleCatalog::MODULE_NFSE],
        'atendimentos' => [CompanyModuleCatalog::MODULE_TICKETS],
    ];

    /**
     * Hubs visíveis para os módulos contratados pela empresa atual.
     *
     * @return array<int, string>
     */
    public static function hubKeysForCompany(): array
    {
        return array_values(array_filter(
            self::hubKeys(),
            fn (string $hub) => CompanyModules::has(self::HUB_MODULES[$hub] ?? []),
        ));
    }

    /**
     * Atalhos para telas analíticas fora do runner do hub.
     *
     * @return array<string, array<int, array{id: string, label: string, description: string, routeName: string, icon: string}>>
     */
    public static function hubShortcuts(): array
    {
        return [
            'financeiro' => [
                [
                    'id' => '_shortcut.dre',
                    'label' => 'DRE gerencial',
                    'description' => 'Demonstração do resultado do exercício por período',
                    'routeName' => 'financial.reports.dre',
                    'icon' => 'chart-column',
                ],
                [
                    'id' => '_shortcut.cash-flow',
                    'label' => 'Fluxo de caixa',
                    'description' => 'Entradas, saídas e visões consolidadas de caixa',
                    'routeName' => 'financial.cash-flow.index',
                    'icon' => 'chart-line',
                ],
            ],
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function cadastros(): array
    {
        return [
            self::def('cadastros.clientes', 'cadastros', 'Clientes', 'partner', 'Relatório de clientes', ['role' => 'client', 'preset' => 'clientes']),
            self::def('cadastros.aniversariantes', 'cadastros', 'Aniversariantes', 'partner', 'Clientes por mês de aniversário', ['role' => 'client', 'preset' => 'aniversariantes']),
            self::def('cadastros.funcionarios', 'cadastros', 'Funcionários', 'partner', 'Relatório de funcionários', ['role' => 'employee', 'preset' => 'funcionarios']),
            self::def('cadastros.fornecedores', 'cadastros', 'Fornecedores', 'partner', 'Relatório de fornecedores', ['role' => 'supplier', 'preset' => 'fornecedores']),
            self::def('cadastros.transportadoras', 'cadastros', 'Transportadoras', 'partner', 'Relatório de transportadoras', ['role' => 'carrier', 'preset' => 'transportadoras']),
            self::def('cadastros.leads', 'cadastros', 'Leads', 'partner', 'Relatório de leads', ['role' => 'lead', 'preset' => 'leads']),
            self::def('cadastros.representantes', 'cadastros', 'Representantes', 'partner', 'Relatório de representantes', ['role' => 'representative', 'preset' => 'representantes']),
            self::def('cadastros.produtos', 'cadastros', 'Produtos', 'product', 'Relatório de produtos', ['is_service' => false]),
            self::def('cadastros.servicos', 'cadastros', 'Serviços', 'product', 'Relatório de serviços', ['is_service' => true]),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function vendas(): array
    {
        return [
            self::def('vendas.vendas', 'vendas', 'Vendas', 'commercial_document', 'Vendas por período', ['types' => ['sale'], 'preset' => 'vendas']),
            self::def('vendas.pdv', 'vendas', 'Vendas PDV', 'commercial_document', 'Vendas realizadas no PDV balcão', ['types' => ['sale'], 'preset' => 'vendas', 'pdv_only' => true]),
            self::def('vendas.trocas', 'vendas', 'Trocas', 'commercial_document', 'Trocas de produtos (devolução com nova venda)', ['types' => ['sale_return'], 'preset' => 'trocas', 'exchange_only' => true]),
            self::def('vendas.produtos_vendidos', 'vendas', 'Produtos vendidos', 'commercial_line', 'Itens de produto vendidos', ['preset' => 'produtos_vendidos', 'item_type' => 'product']),
            self::def('vendas.reservas_faltas', 'vendas', 'Reservas e faltas', 'sale_reservation', 'Pedidos de venda em aberto com reserva ou falta de estoque'),
            self::def('vendas.devolucoes', 'vendas', 'Devoluções', 'commercial_document', 'Devoluções de venda (sem troca)', ['types' => ['sale_return'], 'preset' => 'devolucoes', 'exclude_exchange' => true]),
            self::def('vendas.produtos_devolvidos', 'vendas', 'Produtos devolvidos', 'commercial_line', 'Itens devolvidos', ['preset' => 'produtos_devolvidos', 'item_type' => 'product', 'document_types' => ['sale_return']]),
            self::def('vendas.servicos_prestados', 'vendas', 'Serviços prestados', 'commercial_line', 'Itens de serviço vendidos', ['preset' => 'servicos_prestados', 'item_type' => 'service']),
            self::def('vendas.clientes_mais_compram', 'vendas', 'Clientes que mais compram', 'ranking', 'Ranking de clientes por valor', ['preset' => 'clientes_ranking']),
            self::def('vendas.comissao_venda', 'vendas', 'Comissão por venda', 'commission', 'Comissão por documento de venda', ['preset' => 'comissao_venda']),
            self::def('vendas.comissao_produto', 'vendas', 'Comissão por produto', 'commission', 'Comissão por produto vendido', ['preset' => 'comissao_produto']),
            self::def('vendas.comissao_servico', 'vendas', 'Comissão por serviço', 'commission', 'Comissão por serviço prestado', ['preset' => 'comissao_servico']),
            self::def('vendas.orcamentos', 'vendas', 'Orçamentos', 'commercial_document', 'Orçamentos comerciais', ['types' => ['quotation'], 'preset' => 'orcamentos']),
            self::def('vendas.propostas', 'vendas', 'Propostas', 'commercial_document', 'Propostas comerciais', ['types' => ['proposal'], 'preset' => 'propostas']),
            self::def('vendas.negociacoes', 'vendas', 'Negociações', 'commercial_document', 'Negociações comerciais', ['types' => ['negotiation'], 'preset' => 'negociacoes']),
            self::def('vendas.assinaturas', 'vendas', 'Assinaturas', 'billing_cycle', 'Ciclos de faturamento recorrente (paridade GC)', ['preset' => 'assinaturas']),
            self::def('vendas.abc_produtos', 'vendas', 'Curva ABC — produtos', 'abc', 'Curva ABC de produtos', ['preset' => 'abc_produtos']),
            self::def('vendas.abc_clientes', 'vendas', 'Curva ABC — clientes', 'abc', 'Curva ABC de clientes', ['preset' => 'abc_clientes']),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function os(): array
    {
        return [
            self::def('os.ordens', 'os', 'Ordens de serviço', 'commercial_document', 'Ordens de serviço', ['types' => ['service_order'], 'preset' => 'os']),
            self::def('os.equipamentos', 'os', 'Equipamentos', 'equipment', 'Equipamentos em ordens de serviço', []),
            self::def('os.situacao_tempo', 'os', 'Situação × tempo', 'status_time', 'Tempo em cada situação', ['document_types' => ['service_order']]),
            self::def('os.comissao_vendedores', 'os', 'Comissão de vendedores', 'commission', 'Comissão OS — vendedores', ['preset' => 'comissao_os_vendedor']),
            self::def('os.comissao_tecnicos', 'os', 'Comissão de técnicos', 'commission', 'Comissão OS — técnicos', ['preset' => 'comissao_os_tecnico']),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function campo(): array
    {
        return [
            self::def('campo.visitas', 'campo', 'Visitas de campo', 'field_visit', 'Execuções agendadas (Field Service)', []),
            self::def('campo.pendencias', 'campo', 'Pendências', 'field_pending', 'Pendências registradas em visitas ou O.S.', []),
            self::def('campo.despesas', 'campo', 'Despesas de campo', 'field_expense', 'Despesas de colaboradores em visitas', []),
            self::def('campo.formularios', 'campo', 'Formulários preenchidos', 'field_form_submission', 'Respostas de checklists e formulários', []),
            self::def('campo.situacao_tempo', 'campo', 'Situação × tempo (visita)', 'field_visit_status_time', 'Tempo em cada situação da visita', []),
            self::def('campo.km_rodado', 'campo', 'Km rodado por visita', 'field_visit_km', 'Quilometragem estimada por execução (GPS)', []),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function estoque(): array
    {
        return [
            self::def('estoque.saldo', 'estoque', 'Estoque', 'stock', 'Saldo atual de produtos', ['preset' => 'saldo']),
            self::def('estoque.inventario', 'estoque', 'Inventário na data', 'stock', 'Saldo na data via movimentos', ['preset' => 'inventario']),
            self::def('estoque.movimentacoes', 'estoque', 'Movimentações', 'stock', 'Movimentações de estoque no período', ['preset' => 'movimentacoes']),
            self::def('estoque.transferencias', 'estoque', 'Transferências', 'stock', 'Transferências entre depósitos', ['preset' => 'transferencias']),
            self::def('estoque.cotacoes', 'estoque', 'Cotações', 'commercial_document', 'Cotações de compra', ['types' => ['purchase_quote'], 'preset' => 'cotacoes']),
            self::def('estoque.compras', 'estoque', 'Compras', 'commercial_document', 'Pedidos de compra', ['types' => ['purchase_order'], 'preset' => 'compras']),
            self::def('estoque.produtos_comprados', 'estoque', 'Produtos comprados', 'commercial_line', 'Itens de compra', ['preset' => 'produtos_comprados', 'item_type' => 'product', 'document_types' => ['purchase_order']]),
            self::def('estoque.servicos_contratados', 'estoque', 'Serviços contratados', 'commercial_line', 'Serviços em compras', ['preset' => 'servicos_contratados', 'item_type' => 'service', 'document_types' => ['purchase_order']]),
            self::def('estoque.equipamentos', 'estoque', 'Equipamentos', 'asset', 'Patrimônio e bens seriados', []),
            self::def('estoque.abc_produtos', 'estoque', 'Curva ABC — estoque', 'abc', 'Curva ABC por valor em estoque', ['preset' => 'abc_estoque']),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function financeiro(): array
    {
        return [
            self::def('financeiro.extrato', 'financeiro', 'Extrato', 'financial', 'Extrato financeiro unificado', ['preset' => 'extrato']),
            self::def('financeiro.contas_pagar', 'financeiro', 'Contas a pagar', 'financial', 'Títulos a pagar', ['preset' => 'contas_pagar']),
            self::def('financeiro.contas_receber', 'financeiro', 'Contas a receber', 'financial', 'Títulos a receber', ['preset' => 'contas_receber']),
            self::def('financeiro.centro_custos', 'financeiro', 'Centro de custos', 'financial', 'Movimentação por centro de custo', ['preset' => 'centro_custos']),
            self::def('financeiro.comissao_vendedores', 'financeiro', 'Comissão de vendedores', 'commission', 'Comissão financeira por vendedor', ['preset' => 'comissao_financeiro']),
            self::def('financeiro.plano_contas', 'financeiro', 'Plano de contas', 'financial', 'Movimentação por plano de contas', ['preset' => 'plano_contas']),
            self::def('financeiro.contas_bancarias', 'financeiro', 'Contas bancárias', 'financial', 'Saldos e movimentos por conta', ['preset' => 'contas_bancarias']),
            self::def('financeiro.baixas', 'financeiro', 'Baixas', 'financial', 'Baixas e recebimentos de títulos', ['preset' => 'baixas']),
            self::def('financeiro.boletos', 'financeiro', 'Boletos', 'bank_slip', 'Boletos bancários emitidos', []),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function contratos(): array
    {
        return [
            self::def('contratos.locacoes_clientes', 'contratos', 'Locações de clientes', 'commercial_document', 'Contratos de locação', ['types' => ['rental'], 'preset' => 'locacoes']),
            self::def('contratos.produtos_locados', 'contratos', 'Produtos locados', 'commercial_line', 'Itens em locação', ['preset' => 'produtos_locados', 'item_type' => 'product', 'document_types' => ['rental']]),
            self::def('contratos.servicos_locados', 'contratos', 'Serviços locados', 'commercial_line', 'Itens de serviço em locação', ['preset' => 'servicos_locados', 'item_type' => 'service', 'document_types' => ['rental']]),
            self::def('contratos.equipamentos_locados', 'contratos', 'Locações por equipamento', 'commitment', 'Reservas com bem patrimonial vinculado', ['preset' => 'equipamentos_locados', 'require_asset' => true]),
            self::def('contratos.devolucoes_produtos', 'contratos', 'Devoluções de produtos', 'operational_return', 'Retiradas e devoluções de locação', []),
            self::def('contratos.envios', 'contratos', 'Envios', 'operational_shipment', 'Envios de locação para clientes', []),
            self::def('contratos.vistorias', 'contratos', 'Vistorias', 'inspection', 'Vistorias de retorno de locação', []),
            self::def('contratos.reservas', 'contratos', 'Reservas', 'commitment', 'Reservas de disponibilidade vinculadas a locações', []),
            self::def('contratos.faturamento', 'contratos', 'Faturamento de locação', 'billing_cycle', 'Ciclos de faturamento de contratos de locação', []),
            self::def('contratos.comissao_vendedores', 'contratos', 'Comissão de vendedores', 'commission', 'Comissão em contratos', ['preset' => 'comissao_contrato']),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function atendimentos(): array
    {
        return [
            self::def('atendimentos.chamados', 'atendimentos', 'Chamados', 'commercial_document', 'Chamados de atendimento', ['types' => ['ticket'], 'preset' => 'chamados']),
            self::def('atendimentos.situacao_tempo', 'atendimentos', 'Situação × tempo', 'ticket_stage_time', 'Tempo em cada situação do chamado', []),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function fiscal(): array
    {
        return [
            self::def('fiscal.nfe', 'fiscal', 'NF-e', 'fiscal', 'Notas fiscais eletrônicas', ['fiscal_type' => 'nfe']),
            self::def('fiscal.nfce', 'fiscal', 'NFC-e', 'fiscal', 'Notas fiscais de consumidor', ['fiscal_type' => 'nfce']),
            self::def('fiscal.nfse', 'fiscal', 'NFS-e', 'fiscal', 'Notas fiscais de serviço', ['fiscal_type' => 'nfse']),
        ];
    }

    /**
     * @return array<int, ReportDefinition>
     */
    private static function logs(): array
    {
        return [
            self::def('logs.sistema', 'logs', 'Auditoria do sistema', 'activity', 'Registros de auditoria de atividades', []),
        ];
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private static function def(
        string $id,
        string $hub,
        string $label,
        string $engine,
        string $description = '',
        array $options = [],
    ): ReportDefinition {
        return new ReportDefinition($id, $hub, $label, $engine, $description, $options);
    }

    public static function usesPeriodFilter(ReportDefinition $definition): bool
    {
        if ($definition->option('preset') === 'aniversariantes') {
            return false;
        }

        return match ($definition->engine) {
            'partner', 'product', 'asset' => false,
            'stock' => $definition->option('preset') === 'inventario',
            default => true,
        };
    }

    public static function filterKind(ReportDefinition $definition): string
    {
        if ($definition->option('preset') === 'aniversariantes') {
            return 'birth_month';
        }

        return self::usesPeriodFilter($definition) ? 'period' : 'none';
    }

    public static function searchFilterKey(ReportDefinition $definition): ?string
    {
        return match ($definition->engine) {
            'partner', 'product' => 'name',
            'asset' => 'serial_number',
            'activity' => 'description',
            default => null,
        };
    }

    public static function searchPlaceholder(ReportDefinition $definition): string
    {
        return match (self::searchFilterKey($definition)) {
            'name' => 'Buscar por nome...',
            'serial_number' => 'Buscar por série ou patrimônio...',
            'description' => 'Buscar na descrição...',
            default => 'Buscar...',
        };
    }
}
