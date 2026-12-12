export const RECORD_SHOW_THEMES = {
    overdue: {
        shell: 'border-rose-200/80 from-rose-50 via-white to-orange-50 dark:border-rose-900/50 dark:from-rose-950/40 dark:via-gray-950 dark:to-orange-950/20',
        glow: 'from-rose-500/15 to-transparent',
        iconWrap: 'bg-rose-500 text-white shadow-rose-500/30',
        amount: 'text-rose-700 dark:text-rose-200',
        bar: 'bg-rose-500',
        chip: 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200',
    },
    due_today: {
        shell: 'border-amber-200/80 from-amber-50 via-white to-orange-50 dark:border-amber-900/50 dark:from-amber-950/40 dark:via-gray-950 dark:to-orange-950/20',
        glow: 'from-amber-400/20 to-transparent',
        iconWrap: 'bg-amber-500 text-white shadow-amber-500/30',
        amount: 'text-amber-800 dark:text-amber-200',
        bar: 'bg-amber-500',
        chip: 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-200',
    },
    paid: {
        shell: 'border-emerald-200/80 from-emerald-50 via-white to-teal-50 dark:border-emerald-900/50 dark:from-emerald-950/40 dark:via-gray-950 dark:to-teal-950/20',
        glow: 'from-emerald-400/15 to-transparent',
        iconWrap: 'bg-emerald-500 text-white shadow-emerald-500/30',
        amount: 'text-emerald-700 dark:text-emerald-200',
        bar: 'bg-emerald-500',
        chip: 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200',
    },
    partial: {
        shell: 'border-sky-200/80 from-sky-50 via-white to-indigo-50 dark:border-sky-900/50 dark:from-sky-950/40 dark:via-gray-950 dark:to-indigo-950/20',
        glow: 'from-sky-400/15 to-transparent',
        iconWrap: 'bg-sky-500 text-white shadow-sky-500/30',
        amount: 'text-sky-800 dark:text-sky-200',
        bar: 'bg-sky-500',
        chip: 'bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-200',
    },
    cancelled: {
        shell: 'border-gray-200 from-gray-50 via-white to-slate-50 dark:border-gray-700 dark:from-gray-900 dark:via-gray-950 dark:to-slate-950',
        glow: 'from-gray-400/10 to-transparent',
        iconWrap: 'bg-gray-500 text-white',
        amount: 'text-gray-600 dark:text-gray-300',
        bar: 'bg-gray-400',
        chip: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
    },
    open: {
        shell: 'border-indigo-200/80 from-indigo-50 via-white to-violet-50 dark:border-indigo-900/50 dark:from-indigo-950/40 dark:via-gray-950 dark:to-violet-950/20',
        glow: 'from-indigo-400/15 to-transparent',
        iconWrap: 'bg-indigo-600 text-white shadow-indigo-500/30',
        amount: 'text-indigo-800 dark:text-indigo-200',
        bar: 'bg-indigo-500',
        chip: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950/70 dark:text-indigo-200',
    },
};

const STATUS_THEME = {
    overdue: 'overdue',
    paid: 'paid',
    authorized: 'paid',
    completed: 'paid',
    closed: 'paid',
    resolved: 'paid',
    approved: 'paid',
    invoiced: 'paid',
    cancelled: 'cancelled',
    canceled: 'cancelled',
    inutilized: 'cancelled',
    denied: 'overdue',
    rejected: 'overdue',
    partial: 'partial',
    in_progress: 'partial',
    waiting: 'due_today',
    pending: 'due_today',
    due_today: 'due_today',
    open: 'open',
    draft: 'open',
    issued: 'open',
    active: 'open',
    imported: 'open',
};

export function themeFromStatus(status) {
    return STATUS_THEME[status] ?? 'open';
}

export function resolveShowTheme(theme) {
    return RECORD_SHOW_THEMES[theme] ?? RECORD_SHOW_THEMES.open;
}
