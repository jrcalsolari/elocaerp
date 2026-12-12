<?php

declare(strict_types=1);

namespace App\Automation\Catalog\Modules;

use App\Automation\Catalog\DefaultAgentInstructions;
use App\Enums\AgentAutonomy;
use App\Support\Onboarding\CompanyModuleCatalog as M;

/**
 * Definições de cargos de catálogo agrupadas por módulo.
 */
final class CatalogAgentDefinitions
{
    /**
     * @return array<string, array{
     *     module: string,
     *     name: string,
     *     instructions: string,
     *     autonomy: string,
     *     observe_delivery?: array<string, mixed>|null,
     *     requires_modules: list<list<string>>,
     *     automation: array{name: string, trigger_config: array<string, mixed>, filter_config: ?array<string, mixed>, flow_graph: array<string, mixed>}
     * }>
     */
    public static function all(): array
    {
        return array_merge(
            self::comercial(),
            self::operacao(),
            self::financeiro(),
            self::fiscal(),
            self::atendimento(),
            self::estoque(),
            self::cadastros(),
            self::plataforma(),
        );
    }

    /**
     * Módulos da empresa exigidos por cargo: cada grupo interno é "qualquer um de", e todos os grupos precisam
     * ser atendidos. Cargo ausente = sem exigência (cadastros gerais, resumo da manhã).
     *
     * @var array<string, list<list<string>>>
     */
    private const REQUIRED_MODULES = [
        'conferente-vendas' => [[M::MODULE_SALES, M::MODULE_RENTALS]],
        'expedidor' => [[M::MODULE_RENTALS]],
        'locacao-fim' => [[M::MODULE_RENTALS]],
        'orcamento-sem-retorno' => [[M::MODULE_SALES, M::MODULE_RENTALS]],
        'venda-sem-faturamento' => [[M::MODULE_SALES]],
        'retorno-vistoria' => [[M::MODULE_RENTALS]],
        'envio-pendente' => [[M::MODULE_RENTALS]],
        'reserva-sem-movimento' => [[M::MODULE_RENTALS]],
        'vistoria-aberta' => [[M::MODULE_RENTALS]],
        'cobrador' => [[M::MODULE_FINANCIAL]],
        'pagar-vencendo' => [[M::MODULE_FINANCIAL]],
        'receber-sem-baixa' => [[M::MODULE_FINANCIAL]],
        'nota-rejeitada' => [[M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE]],
        'nota-rascunho-antiga' => [[M::MODULE_NFE, M::MODULE_NFCE, M::MODULE_NFSE]],
        'locacao-sem-nf' => [[M::MODULE_RENTALS], [M::MODULE_NFE, M::MODULE_NFSE]],
        'chamados-sem-responsavel' => [[M::MODULE_TICKETS]],
        'chamado-sem-atualizacao' => [[M::MODULE_TICKETS]],
        'os-campo-pendente' => [[M::MODULE_FIELD]],
        'estoque-minimo' => [[M::MODULE_STOCK]],
        'transferencia-pendente' => [[M::MODULE_STOCK]],
        'produto-sem-dado-fiscal' => [[M::MODULE_NFE, M::MODULE_NFCE]],
    ];

    /**
     * @return list<list<string>>
     */
    public static function requiredModules(string $catalogKey): array
    {
        return self::REQUIRED_MODULES[$catalogKey] ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    private static function entry(
        string $module,
        string $catalogKey,
        string $name,
        AgentAutonomy $autonomy,
        array $automation,
        ?array $observeDelivery = null,
    ): array {
        return [
            $catalogKey => [
                'module' => $module,
                'name' => $name,
                'instructions' => DefaultAgentInstructions::for($catalogKey),
                'autonomy' => $autonomy->value,
                'observe_delivery' => $observeDelivery,
                'requires_modules' => self::requiredModules($catalogKey),
                'automation' => $automation,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function comercial(): array
    {
        return array_merge(
            self::entry('comercial', 'conferente-vendas', 'Conferente de locação e venda', AgentAutonomy::Fix, self::flow(
                'Conferir vendas e locações',
                ['events' => ['commercial.sale.created', 'commercial.sale.updated', 'commercial.rental.created', 'commercial.rental.updated'], 'interval_minutes' => 10],
                ['missing_data' => true],
            )),
            self::entry('comercial', 'expedidor', 'Expedidor', AgentAutonomy::FullWork, self::flow(
                'Locação aprovada → expedição',
                ['events' => ['commercial.rental.approved']],
                null,
            )),
            self::entry('comercial', 'locacao-fim', 'Locação perto do fim', AgentAutonomy::Observe, self::flow(
                'Aviso fim de locação',
                ['daily_at' => '08:00'],
                ['rental_ending_days' => 3],
            )),
            self::entry('comercial', 'orcamento-sem-retorno', 'Orçamento sem retorno', AgentAutonomy::Observe, self::flow(
                'Orçamentos parados',
                ['daily_at' => '09:00'],
                null,
            )),
            self::entry('comercial', 'venda-sem-faturamento', 'Venda aprovada sem faturamento', AgentAutonomy::Observe, self::flow(
                'Vendas aprovadas paradas',
                ['daily_at' => '09:30'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function operacao(): array
    {
        return array_merge(
            self::entry('operacao', 'retorno-vistoria', 'Retorno pede vistoria', AgentAutonomy::FullWork, self::flow(
                'Retorno → vistoria',
                ['events' => ['operation.rental_return.created']],
                null,
            )),
            self::entry('operacao', 'envio-pendente', 'Envio pendente de conclusão', AgentAutonomy::Observe, self::flow(
                'Envios em aberto',
                ['daily_at' => '08:30'],
                null,
            )),
            self::entry('operacao', 'reserva-sem-movimento', 'Reserva sem próximo passo', AgentAutonomy::Observe, self::flow(
                'Reservas paradas',
                ['daily_at' => '10:00'],
                null,
            )),
            self::entry('operacao', 'vistoria-aberta', 'Vistoria aberta há tempo', AgentAutonomy::Observe, self::flow(
                'Vistorias em andamento',
                ['daily_at' => '11:00'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function financeiro(): array
    {
        return array_merge(
            self::entry('financeiro', 'cobrador', 'Cobrador', AgentAutonomy::Fix, self::flow(
                'Cobrança diária',
                ['daily_at' => '08:00'],
                ['financial_overdue' => true],
            )),
            self::entry('financeiro', 'pagar-vencendo', 'Contas a pagar vencendo', AgentAutonomy::Observe, self::flow(
                'Pagamentos da semana',
                ['daily_at' => '08:15'],
                null,
            )),
            self::entry('financeiro', 'receber-sem-baixa', 'Recebíveis aprovados sem baixa', AgentAutonomy::Observe, self::flow(
                'Recebíveis em aberto',
                ['daily_at' => '14:00'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function fiscal(): array
    {
        return array_merge(
            self::entry('fiscal', 'nota-rejeitada', 'Nota rejeitada', AgentAutonomy::Observe, self::flow(
                'Explicar rejeição fiscal',
                ['events' => ['fiscal.document.rejected']],
                null,
            )),
            self::entry('fiscal', 'nota-rascunho-antiga', 'Nota fiscal em rascunho antiga', AgentAutonomy::Observe, self::flow(
                'NF-e paradas em rascunho',
                ['daily_at' => '09:00'],
                null,
            )),
            self::entry('fiscal', 'locacao-sem-nf', 'Locação faturada sem documento fiscal', AgentAutonomy::Observe, self::flow(
                'Faturamento locação sem NF',
                ['daily_at' => '10:30'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function atendimento(): array
    {
        return array_merge(
            self::entry('atendimento', 'chamados-sem-responsavel', 'Chamados sem responsável', AgentAutonomy::Fix, self::flow(
                'Atribuir chamados',
                ['events' => ['ticket.created'], 'interval_minutes' => 10],
                ['unassigned_ticket' => true],
            )),
            self::entry('atendimento', 'chamado-sem-atualizacao', 'Chamado sem interação', AgentAutonomy::Observe, self::flow(
                'Chamados parados',
                ['daily_at' => '11:30'],
                null,
            )),
            self::entry('atendimento', 'os-campo-pendente', 'O.S. de campo pendente', AgentAutonomy::Observe, self::flow(
                'Ordens de serviço em campo',
                ['daily_at' => '07:45'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function estoque(): array
    {
        return array_merge(
            self::entry('estoque', 'estoque-minimo', 'Saldo abaixo do mínimo', AgentAutonomy::Observe, self::flow(
                'Alerta estoque mínimo',
                ['daily_at' => '06:30'],
                null,
            )),
            self::entry('estoque', 'transferencia-pendente', 'Transferência entre depósitos pendente', AgentAutonomy::Observe, self::flow(
                'Transferências não concluídas',
                ['daily_at' => '12:00'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function cadastros(): array
    {
        return array_merge(
            self::entry('cadastros', 'parceiro-incompleto', 'Parceiro com cadastro incompleto', AgentAutonomy::Fix, self::flow(
                'Qualidade de parceiros',
                ['daily_at' => '13:00'],
                null,
            )),
            self::entry('cadastros', 'produto-sem-dado-fiscal', 'Produto sem dados fiscais', AgentAutonomy::Observe, self::flow(
                'Produtos para revisão fiscal',
                ['daily_at' => '15:00'],
                null,
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function plataforma(): array
    {
        return [
            ...self::entry('plataforma', 'resumo-manha', 'Resumo da manhã', AgentAutonomy::Observe, self::flow(
                'Resumo diário',
                ['daily_at' => '08:00'],
                null,
            ), [
                'enabled' => true,
                'audience' => 'team',
                'channels' => ['in_app', 'email'],
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $triggerConfig
     * @param  ?array<string, mixed>  $filterConfig
     * @return array{name: string, trigger_config: array<string, mixed>, filter_config: ?array<string, mixed>, flow_graph: array<string, mixed>}
     */
    private static function flow(string $name, array $triggerConfig, ?array $filterConfig): array
    {
        return [
            'name' => $name,
            'trigger_config' => $triggerConfig,
            'filter_config' => $filterConfig,
            'flow_graph' => [
                'nodes' => [
                    ['id' => 'when-1', 'type' => 'when', 'label' => 'Gatilho configurado'],
                    ['id' => 'if-1', 'type' => 'if', 'label' => 'Filtro opcional'],
                    ['id' => 'agent-1', 'type' => 'agent', 'label' => 'Executar agente'],
                ],
                'edges' => [
                    ['from' => 'when-1', 'to' => 'if-1'],
                    ['from' => 'if-1', 'to' => 'agent-1'],
                ],
            ],
        ];
    }
}
