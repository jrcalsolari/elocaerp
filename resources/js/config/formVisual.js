/** Tokens visuais compartilhados dos formulários (cadastro/edição). */

export const FORM_TONES = {
    indigo: {
        accent: 'bg-indigo-500',
        icon: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300',
        header: 'bg-gradient-to-r from-indigo-50/90 to-transparent dark:from-indigo-950/40',
        chip: 'border-indigo-300 bg-indigo-50 text-indigo-800 dark:border-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-200',
        pill: 'bg-indigo-50 text-indigo-700 ring-indigo-200 dark:bg-indigo-950/70 dark:text-indigo-300 dark:ring-indigo-800',
    },
    sky: {
        accent: 'bg-sky-500',
        icon: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300',
        header: 'bg-gradient-to-r from-sky-50/90 to-transparent dark:from-sky-950/40',
        chip: 'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-700 dark:bg-sky-950/50 dark:text-sky-200',
        pill: 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/70 dark:text-sky-300 dark:ring-sky-800',
    },
    emerald: {
        accent: 'bg-emerald-500',
        icon: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
        header: 'bg-gradient-to-r from-emerald-50/90 to-transparent dark:from-emerald-950/40',
        chip: 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-200',
        pill: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/70 dark:text-emerald-300 dark:ring-emerald-800',
    },
    amber: {
        accent: 'bg-amber-500',
        icon: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300',
        header: 'bg-gradient-to-r from-amber-50/90 to-transparent dark:from-amber-950/40',
        chip: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-200',
        pill: 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-950/70 dark:text-amber-300 dark:ring-amber-800',
    },
    rose: {
        accent: 'bg-rose-500',
        icon: 'bg-rose-100 text-rose-600 dark:bg-rose-950 dark:text-rose-300',
        header: 'bg-gradient-to-r from-rose-50/90 to-transparent dark:from-rose-950/40',
        chip: 'border-rose-300 bg-rose-50 text-rose-800 dark:border-rose-700 dark:bg-rose-950/50 dark:text-rose-200',
        pill: 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-950/70 dark:text-rose-300 dark:ring-rose-800',
    },
    violet: {
        accent: 'bg-violet-500',
        icon: 'bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300',
        header: 'bg-gradient-to-r from-violet-50/90 to-transparent dark:from-violet-950/40',
        chip: 'border-violet-300 bg-violet-50 text-violet-800 dark:border-violet-700 dark:bg-violet-950/50 dark:text-violet-200',
        pill: 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/70 dark:text-violet-300 dark:ring-violet-800',
    },
    slate: {
        accent: 'bg-slate-400',
        icon: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        header: 'bg-gradient-to-r from-slate-50 to-transparent dark:from-slate-800/60',
        chip: 'border-slate-300 bg-slate-50 text-slate-800 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200',
        pill: 'bg-slate-100 text-slate-700 ring-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:ring-slate-700',
    },
};

export function resolveFormTone(tone = 'indigo') {
    return FORM_TONES[tone] ?? FORM_TONES.indigo;
}

const TITLE_ICON_RULES = [
    [/parceiro/, (title) => (title.includes('editar') ? 'user-pen' : 'user-plus')],
    [/produto|serviço/, () => 'box'],
    [/filial|loja/, () => 'building'],
    [/usuário/, () => 'user-gear'],
    [/depósito/, () => 'warehouse'],
    [/situaç/, () => 'flag'],
    [/campo extra/, () => 'sliders'],
    [/plano de conta/, () => 'list'],
    [/pagamento/, () => 'credit-card'],
    [/conta financeira/, () => 'building-columns'],
    [/orçamento/, () => 'file-invoice'],
    [/loca[cç][aã]o/, () => 'file-signature'],
    [/tabela/, () => 'tags'],
    [/envio/, () => 'truck'],
    [/retorno|devolu/, () => 'rotate-left'],
    [/vistoria/, () => 'clipboard-check'],
    [/venda/, () => 'cash-register'],
    [/compra/, () => 'cart-shopping'],
    [/título/, () => 'money-bill'],
    [/documento fiscal/, () => 'file-lines'],
    [/ordem/, () => 'screwdriver-wrench'],
    [/simulador/, () => 'calculator'],
    [/tribut/, () => 'percent'],
    [/natureza/, () => 'file-invoice'],
    [/atividade/, () => 'briefcase'],
    [/contrato/, () => 'file-contract'],
    [/unidade/, () => 'ruler'],
    [/etiqueta/, () => 'tags'],
    [/origem/, () => 'bullhorn'],
    [/classifica/, () => 'layer-group'],
    [/contato/, () => 'address-book'],
    [/endere[cç]o/, () => 'map-location-dot'],
    [/perfil/, () => 'user'],
];

export function inferFormModalIcon(title) {
    if (typeof title !== 'string' || !title.trim()) {
        return 'file-lines';
    }

    const normalized = title.toLowerCase();
    const match = TITLE_ICON_RULES.find(([pattern]) => pattern.test(normalized));

    if (match) {
        return match[1](normalized);
    }

    if (normalized.includes('editar')) {
        return 'pen';
    }

    if (normalized.includes('novo') || normalized.includes('nova')) {
        return 'plus';
    }

    return 'file-lines';
}

export function inferFormModalTone(title) {
    if (typeof title !== 'string') {
        return 'indigo';
    }

    const normalized = title.toLowerCase();

    if (normalized.includes('editar')) {
        return 'violet';
    }

    return 'indigo';
}

export const partnerRoleIcons = {
    is_lead: 'lightbulb',
    is_client: 'user',
    is_supplier: 'truck',
    is_carrier: 'truck-fast',
    is_employee: 'id-badge',
    is_representative: 'handshake',
};
