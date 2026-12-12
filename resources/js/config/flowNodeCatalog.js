export const FLOW_NODE_CATALOG = [
    {
        type: 'when',
        label: 'Quando',
        icon: 'bolt',
        accent: 'amber',
        description: 'Gatilho (evento ou agenda) configurado no cargo.',
        singleton: true,
    },
    {
        type: 'if',
        label: 'Se',
        icon: 'filter',
        accent: 'sky',
        description: 'Só continua se a condição for verdadeira.',
    },
    {
        type: 'agent',
        label: 'Agente',
        icon: 'robot',
        accent: 'indigo',
        description: 'Executa as instruções do cargo escolhido.',
    },
    {
        type: 'flow',
        label: 'Subfluxo',
        icon: 'diagram-project',
        accent: 'slate',
        description: 'Dispara outro fluxo em segundo plano.',
    },
    {
        type: 'connection',
        label: 'Conexão',
        icon: 'plug',
        accent: 'violet',
        description: 'Chama uma ação de API mapeada.',
    },
    {
        type: 'notify',
        label: 'Aviso',
        icon: 'bell',
        accent: 'emerald',
        description: 'Notifica pessoas após a execução.',
    },
];

export const FILTER_PRESETS = [
    {
        id: 'missing_data',
        label: 'Falta dado obrigatório',
        description: 'Transportadora, depósito, etc.',
        config: { missing_data: true },
    },
    {
        id: 'unassigned_ticket',
        label: 'Chamado sem responsável',
        description: 'Fila de atendimento.',
        config: { unassigned_ticket: true },
    },
    {
        id: 'financial_overdue',
        label: 'Títulos em risco',
        description: 'A vencer ou vencidos.',
        config: { financial_overdue: true },
    },
    {
        id: 'rental_ending',
        label: 'Locação terminando',
        description: 'Prazo configurável em dias.',
        config: { rental_ending_days: 7 },
        hasDays: true,
    },
];

export const NOTIFY_AUDIENCES = [
    { value: 'owner', label: 'Responsável do registro' },
    { value: 'team', label: 'Time da área' },
    { value: 'commercial', label: 'Comercial' },
    { value: 'fiscal', label: 'Fiscal' },
];
