import { describeScheduleForLabels } from '@/config/automationSchedule';

const EVENT_LABELS = {
    'commercial.sale.created': 'Venda criada',
    'commercial.sale.updated': 'Venda alterada',
    'commercial.sale.approved': 'Venda aprovada',
    'commercial.rental.created': 'Locação criada',
    'commercial.rental.updated': 'Locação alterada',
    'commercial.rental.approved': 'Locação aprovada',
    'ticket.created': 'Chamado criado',
    'operation.rental_return.created': 'Retorno registrado',
    'fiscal.document.rejected': 'Nota rejeitada',
};

const NODE_META = {
    when: { label: 'Quando', icon: 'bolt', accent: 'amber' },
    if: { label: 'Se', icon: 'filter', accent: 'sky' },
    agent: { label: 'Agente', icon: 'robot', accent: 'indigo' },
    connection: { label: 'Conexão', icon: 'plug', accent: 'violet' },
    notify: { label: 'Aviso', icon: 'bell', accent: 'emerald' },
};

export function eventLabel(key, labelsMap = null) {
    const map = labelsMap ?? EVENT_LABELS;

    return map[key] ?? EVENT_LABELS[key] ?? key;
}

export function describeTriggerConfig(triggerConfig, labelsMap = null) {
    if (!triggerConfig || typeof triggerConfig !== 'object') {
        return 'Gatilho não configurado';
    }

    const parts = [];

    if (Array.isArray(triggerConfig.events) && triggerConfig.events.length > 0) {
        parts.push(triggerConfig.events.map((key) => eventLabel(key, labelsMap)).join(' ou '));
    }

    const scheduleText = describeScheduleForLabels(triggerConfig);
    if (scheduleText) {
        parts.push(scheduleText);
    } else if (triggerConfig.interval_minutes) {
        parts.push(`A cada ${triggerConfig.interval_minutes} minutos`);
    }

    if (parts.length === 0 && triggerConfig.daily_at) {
        parts.push(`Todo dia às ${triggerConfig.daily_at}`);
    }

    return parts.length > 0 ? parts.join(' · ') : 'Gatilho não configurado';
}

const PRESET_SUMMARY_LABELS = {
    missing_data: 'falta dado obrigatório',
    unassigned_ticket: 'chamado sem responsável',
    financial_overdue: 'título em risco',
};

export function describeFilterConfig(filterConfig) {
    if (!filterConfig || typeof filterConfig !== 'object') {
        return 'Sem filtro — roda sempre que o gatilho disparar';
    }

    if (filterConfig.mode === 'tql' && filterConfig.tql) {
        const short = filterConfig.tql.length > 80 ? `${filterConfig.tql.slice(0, 77)}…` : filterConfig.tql;

        return `Condição TQL: ${short}`;
    }

    const parts = [];

    if (filterConfig.missing_data) {
        parts.push(PRESET_SUMMARY_LABELS.missing_data);
    }

    if (filterConfig.unassigned_ticket) {
        parts.push(PRESET_SUMMARY_LABELS.unassigned_ticket);
    }

    if (filterConfig.financial_overdue) {
        parts.push(PRESET_SUMMARY_LABELS.financial_overdue);
    }

    if (filterConfig.rental_ending_days) {
        parts.push(`locação terminando em até ${filterConfig.rental_ending_days} dias`);
    }

    if (parts.length === 0) {
        return 'Filtro personalizado';
    }

    if (parts.length === 1) {
        const single = parts[0];

        if (single.startsWith('locação')) {
            return `Só ${single}`;
        }

        return `Só quando ${single}`;
    }

    const joiner = filterConfig.preset_match === 'all' ? ' e ' : ' ou ';

    return `Quando ${parts.join(joiner)}`;
}

export function resolveFlowNode(node, { agent, automation } = {}) {
    const meta = NODE_META[node.type] ?? NODE_META.agent;

    let title = node.label ?? meta.label;
    let subtitle = null;

    switch (node.type) {
        case 'when':
            title = 'Quando';
            subtitle = describeTriggerConfig(automation?.trigger_config);
            break;
        case 'if': {
            title = 'Se';
            if (node.condition?.tql) {
                subtitle = describeFilterConfig({ mode: 'tql', tql: node.condition.tql });
            } else {
                const localFilter = node.filter ?? automation?.filter_config;
                subtitle = describeFilterConfig(
                    localFilter?.mode ? localFilter : { mode: 'preset', ...localFilter },
                );
            }
            break;
        }
        case 'agent':
            title = agent?.name ?? 'Agente';
            subtitle = agent?.autonomy_label ?? 'Executa o cargo configurado';
            break;
        case 'connection':
            title = node.label ?? 'Chamar API';
            subtitle = 'Envia ou busca dados na conexão mapeada';
            break;
        case 'notify':
            title = node.label ?? 'Avisar';
            subtitle = 'Notifica o time ou o dono';
            break;
        default:
            subtitle = node.label;
            break;
    }

    return { ...meta, title, subtitle };
}

export { NODE_META };
