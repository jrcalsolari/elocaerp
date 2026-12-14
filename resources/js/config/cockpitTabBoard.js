import { getTabLayout } from '@/config/cockpitTabLayouts';
import { findCockpitTab } from '@/config/cockpitTabs';
import { resolveWidgetIcon } from '@/config/cockpitTheme';
import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';

const toneMap = {
    red: 'rose',
    rose: 'rose',
    amber: 'amber',
    green: 'emerald',
    emerald: 'emerald',
    sky: 'sky',
    indigo: 'blue',
    blue: 'blue',
    violet: 'violet',
    purple: 'violet',
    gray: 'blue',
};

const chartPalette = ['#3b82f6', '#34d399', '#a78bfa', '#fb7185', '#38bdf8', '#fbbf24'];

const sectionCopy = {
    comercial: {
        pipeline: ['Pipeline', 'Orçamentos, propostas e negociações.', 'handshake', 'violet'],
    },
    vendas: {
        performance: ['Performance', 'Vendas, pendências e devoluções.', 'cart-shopping', 'emerald'],
    },
    locacoes: {
        status: ['Situação', 'Ativas, fim vencido e vencimentos.', 'calendar-days', 'blue'],
    },
    financeiro: {
        receber: ['Contas a receber', 'Vencidos, a vencer e recebidos.', 'coins', 'emerald'],
        pagar: ['Contas a pagar', 'Vencidos, a vencer e pagos.', 'file-invoice-dollar', 'rose'],
    },
    os: {
        deadlines: ['Prazos', 'Vencidas, hoje e sem prazo.', 'calendar-day', 'rose'],
        priorities: ['Prioridades', 'Distribuição das ordens em aberto.', 'flag', 'amber'],
    },
    operacao: {
        movimentos: ['Movimentos', 'Envios, retornos e vistorias.', 'truck', 'sky'],
    },
    estoque: {
        saldos: ['Saldos', 'Zerados, reservados e movimentações.', 'warehouse', 'amber'],
    },
    compras: {
        compras: ['Compras', 'Cotações e pedidos em aberto.', 'bag-shopping', 'blue'],
    },
    fiscal: {
        fiscal: ['Fiscal', 'Notas pendentes e ciclos de faturamento.', 'file-invoice', 'violet'],
    },
    atendimentos: {
        chamados: ['Chamados', 'Abertos, SLA e encerramento.', 'headset', 'sky'],
    },
    ia: {
        consumo: ['Consumo de IA', 'Tokens e valores do mês da empresa.', 'wand-magic-sparkles', 'violet'],
    },
    campo: {
        agenda: ['Agenda', 'Hoje, atrasadas e amanhã.', 'calendar-day', 'sky'],
        execucao: ['Execução', 'Em andamento, impedidas e SLA.', 'location-crosshairs', 'amber'],
        resultado: ['Resultado', 'Concluídas no dia.', 'circle-check', 'emerald'],
    },
};

export const cockpitTabSubtitles = {
    geral: 'Acompanhe a operação por módulo e identifique rapidamente o que precisa de atenção.',
    comercial: 'Pipeline comercial: orçamentos, propostas e negociações.',
    vendas: 'Performance de vendas e devoluções em aberto.',
    locacoes: 'Locações ativas, vencimentos e pendências operacionais.',
    financeiro: 'Contas a receber e pagar por situação.',
    os: 'Prazos, prioridades e faturamento de ordens de serviço.',
    operacao: 'Envios, retornos e vistorias em andamento.',
    estoque: 'Saldo, reservas e movimentações recentes.',
    compras: 'Cotações e pedidos de compra abertos.',
    fiscal: 'Emissão fiscal e ciclos de faturamento.',
    atendimentos: 'Chamados abertos e SLA violado.',
    campo: 'Visitas agendadas, execução e SLA de despacho.',
    ia: 'Quanto a empresa usou de inteligência artificial: tokens, valores e onde foi usada.',
};

function toneOf(widget) {
    return toneMap[widget?.tone] ?? 'blue';
}

function displayValue(widget) {
    if (widget?.format === 'money') {
        return formatMoney(widget.value ?? 0);
    }

    if (widget?.format === 'percent') {
        return `${Number(widget.value ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
    }

    if (widget?.format === 'text') {
        return widget.value ?? '—';
    }

    return Number(widget?.value ?? 0).toLocaleString('pt-BR');
}

function hintFor(widget) {
    if (widget?.count == null) {
        return null;
    }

    return pluralizePt(widget.count, 'registro');
}

function widgetsFor(widgets, section) {
    if (section.widgetKeys?.length) {
        return section.widgetKeys
            .map((key) => widgets.find((widget) => widget.key === key))
            .filter(Boolean);
    }

    return widgets.filter((widget) => widget.section === section.id);
}

function numericSeries(chart) {
    if (!chart || chart.type === 'gauge') {
        return null;
    }

    const raw = chart.series?.[0]?.data ?? [];

    if (chart.type === 'donut' || chart.type === 'pie') {
        const values = raw.map((point) => Number(point?.y ?? 0)).filter((value) => Number.isFinite(value));
        const categories = raw.map((point) => point?.name ?? '');

        if (!values.length) {
            return null;
        }

        return {
            type: 'columns',
            values: values.slice(0, 6),
            categories: categories.slice(0, 6),
        };
    }

    const values = raw.map((point) => (typeof point === 'number' ? point : Number(point?.y ?? point ?? 0)));

    if (!values.length || values.every((value) => !Number.isFinite(value))) {
        return null;
    }

    const categories = chart.categories ?? [];
    const kind = chart.type === 'areaspline' || chart.type === 'area' || chart.type === 'spline'
        ? 'area'
        : 'column';

    if (chart.type === 'bar' || values.length <= 8) {
        return {
            type: kind === 'area' ? 'area' : (chart.type === 'bar' ? 'columns' : kind),
            values: values.slice(0, 8),
            categories: categories.slice(0, 8),
        };
    }

    const bucket = Math.ceil(values.length / 8);
    const sampled = [];
    const labels = [];

    for (let index = 0; index < values.length; index += bucket) {
        const slice = values.slice(index, index + bucket);
        sampled.push(slice.reduce((sum, value) => sum + value, 0));
        labels.push(categories[index] ?? '');
    }

    return {
        type: kind,
        values: sampled,
        categories: labels,
    };
}

function toMiniChart(chart, color) {
    const series = numericSeries(chart);

    if (!series) {
        return null;
    }

    return {
        type: series.type,
        color,
        categories: series.categories,
        series: series.values,
    };
}

function toStat(widget) {
    return {
        label: widget.label,
        value: widget.value,
        format: widget.format ?? 'number',
        drilldownScope: widget.drilldownScope,
        hint: hintFor(widget),
    };
}

function toKpi(widget) {
    const sparkline = Array.isArray(widget.sparkline) ? widget.sparkline.slice(-8) : [];

    return {
        key: widget.key,
        label: widget.label,
        value: widget.value,
        format: widget.format ?? 'number',
        tone: toneOf(widget),
        icon: resolveWidgetIcon(widget),
        sparkline,
        drilldownScope: widget.drilldownScope,
        hint: hintFor(widget),
    };
}

function chartCard(chart, tab, index) {
    const tones = ['blue', 'emerald', 'violet', 'rose', 'sky', 'amber'];

    return {
        id: chart.id,
        title: chart.title,
        subtitle: chart.series?.[0]?.name || 'Série do período',
        icon: tab.icon,
        tone: tones[index % tones.length],
        stats: [],
        chart: toMiniChart(chart, chartPalette[index % chartPalette.length]),
    };
}

/**
 * Monta o painel elegante de uma aba a partir dos widgets e gráficos já carregados.
 */
export function composeTabBoard(payload) {
    const tabId = payload?.tabId;

    if (!tabId || tabId === 'geral') {
        return null;
    }

    const widgets = payload.widgets ?? [];

    if (!widgets.length) {
        return null;
    }

    const tab = findCockpitTab(tabId);
    const layout = getTabLayout(tabId);
    const sections = (layout?.sections ?? [{ id: 'default', widgetKeys: widgets.map((widget) => widget.key) }])
        .map((section) => ({
            ...section,
            widgets: widgetsFor(widgets, section),
        }))
        .filter((section) => section.widgets.length);

    const kpiWidgets = (sections[0]?.widgets ?? widgets).slice(0, 4);
    const charts = (payload.charts ?? []).filter((chart) => numericSeries(chart));
    let cursor = 0;
    const modules = [];

    if (sections.length > 1) {
        sections.forEach((section) => {
            const copy = sectionCopy[tabId]?.[section.id];
            const chart = charts[cursor];
            const tone = copy?.[3] ?? toneOf(section.widgets[0]);

            modules.push({
                id: section.id,
                title: copy?.[0] ?? section.id,
                subtitle: copy?.[1] ?? cockpitTabSubtitles[tabId],
                icon: copy?.[2] ?? tab.icon,
                tone,
                stats: section.widgets.map(toStat),
                chart: chart ? toMiniChart(chart, chartPalette[cursor % chartPalette.length]) : null,
            });

            if (chart) {
                cursor += 1;
            }
        });
    }

    while (modules.length < 3 && cursor < charts.length) {
        const card = chartCard(charts[cursor], tab, modules.length);
        if (card.chart) {
            modules.push(card);
        }
        cursor += 1;
    }

    const alerts = widgets
        .filter((widget) => ['red', 'rose', 'amber'].includes(widget.tone) && Number(widget.value) > 0)
        .slice(0, 4)
        .map((widget) => ({
            id: widget.key,
            module: widget.label,
            icon: resolveWidgetIcon(widget),
            tone: widget.tone === 'amber' ? 'amber' : 'rose',
            message: hintFor(widget) ? `${displayValue(widget)} · ${hintFor(widget)}` : displayValue(widget),
            severity: widget.tone === 'amber' ? 'media' : 'alta',
            drilldownScope: widget.drilldownScope,
        }));

    const featured = [...widgets]
        .filter((widget) => widget.format === 'money' && Number(widget.value) > 0)
        .sort((left, right) => Number(right.value) - Number(left.value))[0]
        ?? widgets.find((widget) => Number(widget.value) > 0)
        ?? kpiWidgets[0];
    const attention = alerts[0];
    const secondary = widgets.find((widget) => widget.key !== featured?.key && Number(widget.value) > 0) ?? featured;

    return {
        alertsTitle: 'Alertas',
        kpis: kpiWidgets.map(toKpi),
        modules,
        alerts,
        summary: {
            highlights: [
                {
                    id: 'best',
                    label: 'Principal indicador',
                    title: featured?.label ?? tab.label,
                    detail: featured ? displayValue(featured) : '—',
                    icon: 'trophy',
                    tone: 'emerald',
                },
                {
                    id: 'attention',
                    label: 'Atenção requerida',
                    title: attention?.module ?? 'Operação',
                    detail: attention?.message ?? 'Nenhum alerta no momento',
                    icon: 'triangle-exclamation',
                    tone: attention ? 'rose' : 'emerald',
                },
                {
                    id: 'next',
                    label: 'Também em foco',
                    title: secondary?.label ?? tab.label,
                    detail: secondary ? displayValue(secondary) : '—',
                    icon: 'chart-line',
                    tone: 'blue',
                },
            ],
            bullets: widgets.slice(0, 4).map((widget) => `${widget.label}: ${displayValue(widget)}${hintFor(widget) ? ` (${hintFor(widget)})` : ''}.`),
        },
    };
}
