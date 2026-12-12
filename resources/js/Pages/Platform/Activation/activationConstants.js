/** Nome do módulo na UI (sidebar, abas, permissões, assistentes). */
export const IMPLANTER_AGENT_NAME = 'Implanter Agent';

export const FILE_STATE_LABELS = {
    received: 'Recebido',
    interpreted: 'Interpretado',
    validated: 'Validado',
    staged: 'Pronto p/ implantação',
    effected: 'Efetivado',
    skipped: 'Ignorado',
    error: 'Erro',
};

export const PROPOSAL_KIND_ORDER = [
    'branch',
    'warehouse',
    'payment_method',
    'product_supplier',
    'tax_group_create',
    'tax_group_rules',
    'product_tax_group',
    'fiscal_finding',
    'partner',
    'product',
    'operation_nature',
    'financial_title',
    'commercial_document',
];

export const FISCAL_PROPOSAL_KINDS = [
    'tax_group_create',
    'tax_group_rules',
    'product_tax_group',
    'fiscal_finding',
];

/** Agrupamento na etapa Propostas. */
export const PROPOSAL_KIND_GROUPS = [
    {
        id: 'cadastros',
        title: 'Cadastros',
        kinds: [
            'branch',
            'warehouse',
            'partner',
            'product',
            'operation_nature',
            'payment_method',
            'product_supplier',
        ],
    },
    {
        id: 'tributacao',
        title: 'Tributação',
        kinds: ['tax_group_create', 'tax_group_rules', 'product_tax_group', 'fiscal_finding'],
    },
    {
        id: 'documentos',
        title: 'Documentos',
        kinds: ['financial_title', 'commercial_document'],
    },
];

export const PROPOSAL_KIND_META = {
    partner: {
        title: 'Parceiros',
        subtitle: 'Clientes, fornecedores e demais parceiros',
        icon: 'users',
        bulkLabel: 'Aprovar parceiros',
    },
    product: {
        title: 'Produtos',
        subtitle: 'Itens de cadastro sugeridos pelas notas',
        icon: 'box',
        bulkLabel: 'Aprovar produtos',
    },
    operation_nature: {
        title: 'Naturezas de operação',
        subtitle: 'CFOP e natureza fiscal',
        icon: 'tags',
        bulkLabel: 'Aprovar naturezas',
    },
    financial_title: {
        title: 'Títulos financeiros',
        subtitle: 'Contas e parcelas sugeridas',
        icon: 'money-bill-wave',
        bulkLabel: 'Aprovar títulos',
    },
    commercial_document: {
        title: 'Documentos comerciais',
        subtitle: 'Vendas, compras e devoluções',
        icon: 'file-invoice',
        bulkLabel: 'Aprovar comerciais',
    },
    tax_group_create: {
        title: 'Novos grupos',
        subtitle: 'Grupos tributários sugeridos pela análise',
        icon: 'layer-group',
        bulkLabel: 'Aprovar novos grupos',
    },
    tax_group_rules: {
        title: 'Regras de grupos',
        subtitle: 'Ajustes de ICMS, PIS, COFINS e demais regras',
        icon: 'scale-balanced',
        bulkLabel: 'Aprovar regras',
    },
    product_tax_group: {
        title: 'Vínculo produto × grupo',
        subtitle: 'Grupo tributário padrão por produto',
        icon: 'link',
        bulkLabel: 'Aprovar vínculos',
    },
    branch: {
        title: 'Filiais',
        subtitle: 'CNPJ emitente/destinatário do tenant',
        icon: 'building',
        bulkLabel: 'Aceitar filiais',
    },
    warehouse: {
        title: 'Depósitos',
        subtitle: 'Depósito padrão por filial',
        icon: 'warehouse',
        bulkLabel: 'Aceitar depósitos',
    },
    product_supplier: {
        title: 'Produto × fornecedor',
        subtitle: 'SKU do fornecedor nas notas',
        icon: 'link',
        bulkLabel: 'Aceitar vínculos',
    },
    payment_method: {
        title: 'Formas de pagamento',
        subtitle: 'tPag das NF-e / NFC-e',
        icon: 'credit-card',
        bulkLabel: 'Aceitar formas',
    },
    fiscal_finding: {
        title: 'Riscos (informativo)',
        subtitle: 'Achados para ciência — não entram em aprovar tudo',
        icon: 'triangle-exclamation',
        bulkLabel: 'Registrar ciência',
    },
};

export const PROPOSALS_PAGE_SIZE = 12;

/** XMLs por requisição HTTP (envio e processamento síncrono no servidor). */
export const ACTIVATION_XML_UPLOAD_BATCH_SIZE = 20;

/** Aceitar/rejeitar proposta — sem insights, arquivos nem dashboard (evita “reload” pesado). */
export const ACTIVATION_PROPOSAL_DECISION_RELOAD_ONLY = [
    'proposals',
    'proposalsPendingByKind',
    'proposalFilters',
    'selectedProject',
    'journey',
    'fiscalGate',
    'flash',
];

/** Aprovação em massa — inclui resumo de entidades na Confirmação. */
export const ACTIVATION_PROPOSAL_BULK_RELOAD_ONLY = [
    ...ACTIVATION_PROPOSAL_DECISION_RELOAD_ONLY,
    'entityDiscovery',
];

/** Troca de filtro/página da lista de notas — não recarrega jornada nem dashboard. */
export const ACTIVATION_FILE_LIST_RELOAD_ONLY = ['files', 'fileFilters', 'flash'];

/** Aceite em massa terminou: só propostas e contagens, sem remontar coleta/diagnóstico. */
export const ACTIVATION_PROPOSALS_SYNC_RELOAD_ONLY = [
    'proposals',
    'proposalsPendingByKind',
    'proposalFilters',
    'selectedProject',
    'journey',
    'fiscalGate',
    'longRunningTask',
    'entityDiscovery',
    'projects',
];

/** Fila de XML: só lista de notas e insights de arquivo. */
export const ACTIVATION_FILES_SYNC_RELOAD_ONLY = [
    'files',
    'fileFilters',
    'insights',
    'selectedProject',
    'longRunningTask',
    'projects',
];

/** Atualização da fila: lista e jornada, sem remontar o dashboard (evita pular o scroll). */
export const ACTIVATION_PROGRESS_RELOAD_ONLY = [
    'selectedProject',
    'files',
    'fileFilters',
    'insights',
    'journey',
    'fiscalGate',
    'longRunningTask',
    'projects',
];

/** Props recarregadas ao trocar o projeto (POST inertia.workspace, URL limpa). */
export const ACTIVATION_PROJECT_RELOAD_ONLY = [
    'selectedProject',
    'files',
    'fileFilters',
    'proposals',
    'proposalsPendingByKind',
    'proposalFilters',
    'proposalHistory',
    'proposalHistoryFilters',
    'readiness',
    'insights',
    'advisor',
    'fiscalAnalysisReport',
    'fiscalPendingByKind',
    'fiscalGate',
    'journey',
    'entityDiscovery',
    'diagnosticDashboard',
    'diagnosticFilters',
    'diagnosticSlice',
    'longRunningTask',
];