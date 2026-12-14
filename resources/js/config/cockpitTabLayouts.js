/**
 * Layout bento por aba — ordem, grid e tamanhos (sem títulos de seção).
 */
export const cockpitTabLayouts = {
    geral: {
        sections: [
            {
                id: 'receber',
                widgetKeys: ['receivable_overdue', 'receivable_today', 'receivable_upcoming_7d'],
                widgetSizes: {
                    receivable_overdue: 'hero',
                    receivable_today: 'md',
                    receivable_upcoming_7d: 'md',
                },
            },
            {
                id: 'pagar',
                widgetKeys: ['payable_overdue', 'payable_today', 'payable_upcoming_7d'],
                widgetSizes: {
                    payable_overdue: 'hero',
                    payable_today: 'md',
                    payable_upcoming_7d: 'md',
                },
            },
            {
                id: 'operacao',
                gridColumns: 4,
                widgetKeys: ['active_rentals', 'open_shipments', 'partners_count', 'products_count'],
                widgetSizes: {
                    active_rentals: 'sm',
                    open_shipments: 'sm',
                    partners_count: 'sm',
                    products_count: 'sm',
                },
            },
        ],
    },
    comercial: {
        sections: [
            {
                id: 'pipeline',
                gridColumns: 3,
                widgetKeys: ['open_quotations', 'open_proposals', 'open_negotiations'],
                widgetSizes: {
                    open_quotations: 'lg',
                    open_proposals: 'md',
                    open_negotiations: 'md',
                },
            },
        ],
    },
    vendas: {
        sections: [
            {
                id: 'performance',
                gridColumns: 4,
                widgetKeys: ['sales_today', 'sales_month', 'sales_pending', 'sale_returns'],
                widgetSizes: {
                    sales_today: 'hero',
                    sales_month: 'lg',
                    sales_pending: 'md',
                    sale_returns: 'md',
                },
            },
        ],
    },
    locacoes: {
        sections: [
            {
                id: 'status',
                gridColumns: 4,
                widgetKeys: ['rentals_active', 'rentals_overdue', 'rentals_expiring', 'rentals_partial_shipment'],
                widgetSizes: {
                    rentals_active: 'hero',
                    rentals_overdue: 'lg',
                    rentals_expiring: 'lg',
                    rentals_partial_shipment: 'md',
                },
            },
        ],
    },
    financeiro: {
        sections: [
            {
                id: 'receber',
                gridColumns: 4,
                widgetKeys: ['receivable_overdue', 'receivable_due_today', 'receivable_upcoming', 'receivable_received'],
                widgetSizes: {
                    receivable_overdue: 'md',
                    receivable_due_today: 'md',
                    receivable_upcoming: 'md',
                    receivable_received: 'md',
                },
            },
            {
                id: 'pagar',
                gridColumns: 4,
                widgetKeys: ['payable_overdue', 'payable_due_today', 'payable_upcoming', 'payable_received'],
                widgetSizes: {
                    payable_overdue: 'md',
                    payable_due_today: 'md',
                    payable_upcoming: 'md',
                    payable_received: 'md',
                },
            },
        ],
    },
    os: {
        sections: [
            {
                id: 'deadlines',
                gridColumns: 5,
                widgetKeys: [
                    'deadline_overdue',
                    'deadline_today',
                    'deadline_tomorrow',
                    'deadline_future',
                    'deadline_no_due',
                ],
                widgetSizes: {
                    deadline_overdue: 'md',
                    deadline_today: 'md',
                    deadline_tomorrow: 'md',
                    deadline_future: 'md',
                    deadline_no_due: 'md',
                },
            },
            {
                id: 'priorities',
                gridColumns: 5,
                widgetKeys: [
                    'priority_low',
                    'priority_medium',
                    'priority_high',
                    'priority_urgent',
                    'priority_very_urgent',
                ],
                widgetSizes: {
                    priority_low: 'sm',
                    priority_medium: 'sm',
                    priority_high: 'sm',
                    priority_urgent: 'sm',
                    priority_very_urgent: 'sm',
                },
            },
        ],
    },
    operacao: {
        sections: [
            {
                id: 'movimentos',
                gridColumns: 3,
                widgetKeys: ['open_shipments', 'open_returns', 'pending_inspections'],
                widgetSizes: {
                    open_shipments: 'lg',
                    open_returns: 'lg',
                    pending_inspections: 'hero',
                },
            },
        ],
    },
    estoque: {
        sections: [
            {
                id: 'saldos',
                gridColumns: 3,
                widgetKeys: ['stock_zero', 'stock_reserved', 'stock_movements_week'],
                widgetSizes: {
                    stock_zero: 'hero',
                    stock_reserved: 'md',
                    stock_movements_week: 'md',
                },
            },
        ],
    },
    compras: {
        sections: [
            {
                id: 'compras',
                gridColumns: 2,
                widgetKeys: ['purchase_quotes', 'purchase_orders'],
                widgetSizes: {
                    purchase_quotes: 'lg',
                    purchase_orders: 'hero',
                },
            },
        ],
    },
    fiscal: {
        sections: [
            {
                id: 'fiscal',
                gridColumns: 3,
                widgetKeys: ['fiscal_pending', 'billing_pending', 'billing_due_month'],
                widgetSizes: {
                    fiscal_pending: 'hero',
                    billing_pending: 'md',
                    billing_due_month: 'md',
                },
            },
        ],
    },
    atendimentos: {
        sections: [
            {
                id: 'chamados',
                gridColumns: 3,
                widgetKeys: ['tickets_open', 'tickets_sla_risk', 'tickets_resolved'],
                widgetSizes: {
                    tickets_open: 'hero',
                    tickets_sla_risk: 'lg',
                    tickets_resolved: 'md',
                },
            },
        ],
    },
    campo: {
        sections: [
            {
                id: 'agenda',
                gridColumns: 3,
                widgetKeys: ['field_visits_today', 'field_visits_overdue', 'field_visits_tomorrow'],
                widgetSizes: {
                    field_visits_today: 'hero',
                    field_visits_overdue: 'lg',
                    field_visits_tomorrow: 'md',
                },
            },
            {
                id: 'execucao',
                gridColumns: 3,
                widgetKeys: ['field_visits_active', 'field_visits_impeded', 'field_sla_risk'],
                widgetSizes: {
                    field_visits_active: 'md',
                    field_visits_impeded: 'md',
                    field_sla_risk: 'lg',
                },
            },
            {
                id: 'resultado',
                gridColumns: 1,
                widgetKeys: ['field_visits_completed_today'],
                widgetSizes: {
                    field_visits_completed_today: 'md',
                },
            },
        ],
    },
    ia: {
        sections: [
            {
                id: 'consumo',
                gridColumns: 4,
                widgetKeys: ['ai_tokens_month', 'ai_cost_month', 'ai_calls_month', 'ai_cost_last_month'],
                widgetSizes: {
                    ai_tokens_month: 'hero',
                    ai_cost_month: 'lg',
                    ai_calls_month: 'md',
                    ai_cost_last_month: 'md',
                },
            },
        ],
    },
};

export function getTabLayout(tabId) {
    return cockpitTabLayouts[tabId] ?? null;
}

export function enrichWidgets(widgets = [], tabId) {
    const layout = getTabLayout(tabId);

    if (!layout) {
        return widgets;
    }

    const sizeMap = {};
    layout.sections?.forEach((section) => {
        Object.entries(section.widgetSizes ?? {}).forEach(([key, size]) => {
            sizeMap[key] = size;
        });
    });

    return widgets.map((widget) => ({
        ...widget,
        size: widget.size ?? sizeMap[widget.key] ?? 'md',
    }));
}

export function resolveSections(payload, tabId) {
    const layout = getTabLayout(tabId);
    const layoutSectionsById = Object.fromEntries(
        (layout?.sections ?? []).map((section) => [section.id, section]),
    );

    if (payload?.sections?.length) {
        return payload.sections.map((section) => {
            const layoutSection = layoutSectionsById[section.id] ?? null;

            if (!layoutSection) {
                return section;
            }

            return {
                id: section.id,
                gridColumns: section.gridColumns ?? layoutSection.gridColumns,
                widgetKeys: section.widgetKeys ?? layoutSection.widgetKeys,
                widgetSizes: section.widgetSizes ?? layoutSection.widgetSizes,
            };
        });
    }

    if (layout?.sections?.length) {
        return layout.sections;
    }

    return [{
        id: 'default',
        widgetKeys: (payload?.widgets ?? []).map((widget) => widget.key),
    }];
}

export function widgetsForSection(widgets, section) {
    if (section.widgetKeys?.length) {
        return widgets.filter((widget) => section.widgetKeys.includes(widget.key));
    }

    return widgets.filter((widget) => widget.section === section.id);
}
