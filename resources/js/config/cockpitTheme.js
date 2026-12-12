export const widgetIcons = {
    receivable_today: 'arrow-down',
    payable_today: 'arrow-up',
    active_rentals: 'calendar-days',
    open_shipments: 'truck',
    partners_count: 'users',
    products_count: 'boxes-stacked',
    receivable_overdue: 'triangle-exclamation',
    receivable_due_today: 'clock',
    receivable_upcoming: 'calendar',
    receivable_upcoming_7d: 'calendar',
    receivable_received: 'circle-check',
    payable_overdue: 'triangle-exclamation',
    payable_due_today: 'clock',
    payable_upcoming: 'calendar',
    payable_upcoming_7d: 'calendar',
    payable_received: 'circle-check',
    open_quotations: 'file-invoice',
    open_proposals: 'file-signature',
    open_negotiations: 'handshake',
    sales_today: 'cart-shopping',
    sales_month: 'chart-line',
    sales_pending: 'hourglass-half',
    sale_returns: 'rotate-left',
    rentals_active: 'key',
    rentals_expiring: 'bell',
    rentals_partial_shipment: 'dolly',
    rentals_partial_return: 'reply',
    deadline_overdue: 'calendar-xmark',
    deadline_today: 'calendar-day',
    deadline_tomorrow: 'calendar-plus',
    deadline_future: 'calendar-week',
    deadline_no_due: 'calendar-minus',
    open_returns: 'reply-all',
    pending_inspections: 'clipboard-check',
    stock_zero: 'warehouse',
    stock_reserved: 'lock',
    stock_movements_week: 'arrows-left-right',
    purchase_quotes: 'file-circle-question',
    purchase_orders: 'bag-shopping',
    fiscal_pending: 'file-invoice-dollar',
    billing_pending: 'receipt',
    billing_due_month: 'calendar-check',
    tickets_open: 'headset',
    tickets_sla_risk: 'gauge-high',
    tickets_resolved: 'circle-check',
};

export const toneStyles = {
    red: {
        accentBar: 'from-red-500 to-rose-400',
        surface: 'from-red-50/90 via-white to-white dark:from-red-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-red-200/90 dark:border-red-900/70',
        icon: 'bg-red-100 text-red-700 ring-1 ring-red-200/80 dark:bg-red-950 dark:text-red-300 dark:ring-red-900/60',
        value: 'text-red-800 dark:text-red-100',
        spark: '#ef4444',
    },
    amber: {
        accentBar: 'from-amber-500 to-orange-400',
        surface: 'from-amber-50/90 via-white to-white dark:from-amber-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-amber-200/90 dark:border-amber-900/70',
        icon: 'bg-amber-100 text-amber-800 ring-1 ring-amber-200/80 dark:bg-amber-950 dark:text-amber-200 dark:ring-amber-900/60',
        value: 'text-amber-900 dark:text-amber-50',
        spark: '#f59e0b',
    },
    sky: {
        accentBar: 'from-sky-500 to-cyan-400',
        surface: 'from-sky-50/90 via-white to-white dark:from-sky-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-sky-200/90 dark:border-sky-900/70',
        icon: 'bg-sky-100 text-sky-800 ring-1 ring-sky-200/80 dark:bg-sky-950 dark:text-sky-200 dark:ring-sky-900/60',
        value: 'text-sky-900 dark:text-sky-50',
        spark: '#0ea5e9',
    },
    green: {
        accentBar: 'from-emerald-500 to-green-400',
        surface: 'from-emerald-50/90 via-white to-white dark:from-emerald-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-emerald-200/90 dark:border-emerald-900/70',
        icon: 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-200/80 dark:bg-emerald-950 dark:text-emerald-200 dark:ring-emerald-900/60',
        value: 'text-emerald-900 dark:text-emerald-50',
        spark: '#10b981',
    },
    indigo: {
        accentBar: 'from-indigo-500 to-violet-400',
        surface: 'from-indigo-50/90 via-white to-white dark:from-indigo-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-indigo-200/90 dark:border-indigo-900/70',
        icon: 'bg-indigo-100 text-indigo-800 ring-1 ring-indigo-200/80 dark:bg-indigo-950 dark:text-indigo-200 dark:ring-indigo-900/60',
        value: 'text-indigo-900 dark:text-indigo-50',
        spark: '#6366f1',
    },
    rose: {
        accentBar: 'from-rose-500 to-pink-400',
        surface: 'from-rose-50/90 via-white to-white dark:from-rose-950/50 dark:via-gray-900 dark:to-gray-900',
        border: 'border-rose-200/90 dark:border-rose-900/70',
        icon: 'bg-rose-100 text-rose-800 ring-1 ring-rose-200/80 dark:bg-rose-950 dark:text-rose-200 dark:ring-rose-900/60',
        value: 'text-rose-900 dark:text-rose-50',
        spark: '#f43f5e',
    },
    gray: {
        accentBar: 'from-slate-400 to-gray-400',
        surface: 'from-slate-50/90 via-white to-white dark:from-slate-900/60 dark:via-gray-900 dark:to-gray-900',
        border: 'border-gray-200/90 dark:border-gray-700/80',
        icon: 'bg-gray-100 text-gray-700 ring-1 ring-gray-200/80 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700/60',
        value: 'text-gray-900 dark:text-gray-100',
        spark: '#64748b',
    },
};

/** Spans no grid 12 colunas — só quando a seção usa layout bento misto. */
export const sizeSpans = {
    hero: 'col-span-12 sm:col-span-6',
    lg: 'col-span-12 sm:col-span-6 lg:col-span-4',
    md: 'col-span-6 sm:col-span-4 lg:col-span-3',
    sm: 'col-span-6 sm:col-span-4 lg:col-span-3',
};

const equalGridByCount = {
    2: 'grid grid-cols-1 gap-3 sm:grid-cols-2',
    3: 'grid grid-cols-1 gap-3 sm:grid-cols-3',
    4: 'grid grid-cols-2 gap-3 lg:grid-cols-4',
    5: 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5',
    8: 'grid grid-cols-2 gap-3 lg:grid-cols-4',
};

export function resolveSectionGrid(widgets = [], section = null) {
    const count = widgets.length;

    if (!count) {
        return { className: 'grid gap-3', fillCell: true };
    }

    if (section?.gridColumns && equalGridByCount[section.gridColumns]) {
        return {
            className: `${equalGridByCount[section.gridColumns]} auto-rows-fr`,
            fillCell: true,
        };
    }

    const sizes = new Set(widgets.map((widget) => widget.size ?? 'md'));

    if (sizes.size === 1 && equalGridByCount[count]) {
        return {
            className: `${equalGridByCount[count]} auto-rows-fr`,
            fillCell: true,
        };
    }

    return {
        className: 'grid grid-cols-12 gap-3 auto-rows-fr',
        fillCell: false,
    };
}

export const chartColors = [
    '#6366f1',
    '#0ea5e9',
    '#10b981',
    '#f59e0b',
    '#ef4444',
    '#8b5cf6',
    '#14b8a6',
    '#f97316',
];

export function highchartsTheme() {
    const isDark = typeof document !== 'undefined'
        && document.documentElement.classList.contains('dark');

    return {
        chart: {
            style: { fontFamily: 'inherit' },
            backgroundColor: 'transparent',
            animation: true,
        },
        title: {
            style: {
                fontSize: '15px',
                fontWeight: '600',
                color: isDark ? '#f3f4f6' : '#111827',
            },
        },
        xAxis: {
            lineColor: isDark ? '#374151' : '#e5e7eb',
            tickColor: isDark ? '#374151' : '#e5e7eb',
            labels: { style: { color: isDark ? '#9ca3af' : '#6b7280', fontSize: '11px' } },
            gridLineColor: isDark ? '#1f2937' : '#f3f4f6',
        },
        yAxis: {
            gridLineColor: isDark ? '#1f2937' : '#f3f4f6',
            labels: { style: { color: isDark ? '#9ca3af' : '#6b7280', fontSize: '11px' } },
            title: { style: { color: isDark ? '#9ca3af' : '#6b7280' } },
        },
        legend: {
            itemStyle: { color: isDark ? '#d1d5db' : '#374151', fontSize: '12px' },
        },
        tooltip: {
            backgroundColor: isDark ? '#111827' : '#ffffff',
            borderColor: isDark ? '#374151' : '#e5e7eb',
            style: { color: isDark ? '#f9fafb' : '#111827', fontSize: '12px' },
        },
        dataLabelColor: isDark ? '#e5e7eb' : '#374151',
        connectorColor: isDark ? '#9ca3af' : '#6b7280',
        plotOptions: {
            series: {
                animation: { duration: 600 },
            },
        },
        credits: { enabled: false },
    };
}

export function resolveWidgetIcon(widget) {
    return widget.icon ?? widgetIcons[widget.key] ?? 'chart-simple';
}

export function resolveWidgetSize(widget, fallback = 'md') {
    return widget.size ?? fallback;
}
