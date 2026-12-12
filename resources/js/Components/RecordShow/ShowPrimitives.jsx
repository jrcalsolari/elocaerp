import Icon from '@/Components/Icon';

const GRID_COLUMNS = {
    1: 'grid-cols-1',
    2: 'grid-cols-1 sm:grid-cols-2',
    3: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-3',
    4: 'grid-cols-1 sm:grid-cols-2 xl:grid-cols-4',
};

/**
 * Grade de campos de uma seção (rótulo acima, valor abaixo).
 */
export function ShowFieldGrid({ columns = 2, children, className = '' }) {
    return (
        <dl className={`grid gap-x-6 gap-y-4 ${GRID_COLUMNS[columns] ?? GRID_COLUMNS[2]} ${className}`.trim()}>
            {children}
        </dl>
    );
}

export function ShowDetailField({ label, value, icon = null, hint = null, mono = false, emphasize = false, span = 1, tourField = null }) {
    const spanClass = span === 'full' ? 'col-span-full' : span === 2 ? 'sm:col-span-2' : undefined;
    const empty = value === null || value === undefined || value === '';

    return (
        <div className={spanClass} {...(tourField ? { 'data-tour-field': tourField } : {})}>
            <dt className="flex items-center gap-1.5 text-xs font-medium text-gray-500 dark:text-gray-400">
                {icon && <Icon name={icon} className="text-[11px] text-gray-400 dark:text-gray-500" />}
                {label}
            </dt>
            <dd
                className={`mt-1 break-words text-sm ${
                    empty
                        ? 'text-gray-400 dark:text-gray-500'
                        : emphasize
                          ? 'font-semibold text-gray-950 dark:text-white'
                          : 'font-medium text-gray-900 dark:text-gray-100'
                } ${mono ? 'font-mono text-xs tracking-tight' : ''}`}
            >
                {empty ? '—' : value}
            </dd>
            {hint && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{hint}</p>}
        </div>
    );
}

const METRIC_TONES = {
    neutral: { card: 'border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900', icon: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' },
    positive: { card: 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900 dark:bg-emerald-950/30', icon: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300' },
    warning: { card: 'border-amber-200 bg-amber-50/70 dark:border-amber-900 dark:bg-amber-950/30', icon: 'bg-amber-100 text-amber-700 dark:bg-amber-900/60 dark:text-amber-300' },
    danger: { card: 'border-rose-200 bg-rose-50/70 dark:border-rose-900 dark:bg-rose-950/30', icon: 'bg-rose-100 text-rose-700 dark:bg-rose-900/60 dark:text-rose-300' },
    accent: { card: 'border-indigo-200 bg-indigo-50/70 dark:border-indigo-900 dark:bg-indigo-950/30', icon: 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-300' },
};

export function ShowMetricCard({ label, value, hint, tone = 'neutral', icon = null }) {
    const visual = METRIC_TONES[tone] ?? METRIC_TONES.neutral;

    return (
        <div className={`rounded-2xl border p-4 ${visual.card}`}>
            <div className="flex items-center gap-2">
                {icon && (
                    <span className={`flex h-7 w-7 items-center justify-center rounded-lg ${visual.icon}`}>
                        <Icon name={icon} className="text-xs" />
                    </span>
                )}
                <p className="text-xs font-medium text-gray-500 dark:text-gray-400">{label}</p>
            </div>
            <p className="mt-2 text-xl font-semibold tabular-nums tracking-tight text-gray-950 dark:text-white">{value}</p>
            {hint && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{hint}</p>}
        </div>
    );
}

/**
 * Bloco de conteúdo da tela de detalhe. `flush` tira o espaçamento interno (tabelas e listas de ponta a ponta).
 */
export function ShowSection({
    title,
    icon = null,
    description = null,
    count = null,
    action = null,
    flush = false,
    children,
    className = '',
}) {
    const hasHeader = Boolean(title || action);

    return (
        <section className={`rounded-2xl border border-gray-200/80 bg-white shadow-sm shadow-gray-900/[0.03] dark:border-gray-800 dark:bg-gray-900 ${className}`.trim()}>
            {hasHeader && (
                <header className={`flex items-start gap-3 px-5 pt-4 ${flush ? 'border-b border-gray-100 pb-3 dark:border-gray-800' : 'pb-1'}`}>
                    {icon && (
                        <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-50 to-violet-50 text-indigo-600 ring-1 ring-inset ring-indigo-100 dark:from-indigo-950/70 dark:to-violet-950/50 dark:text-indigo-300 dark:ring-indigo-900/60">
                            <Icon name={icon} className="text-xs" />
                        </span>
                    )}
                    <div className="min-w-0 flex-1">
                        <h3 className="flex items-center gap-2 text-sm font-semibold text-gray-900 dark:text-gray-100">
                            {title}
                            {count != null && (
                                <span className="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold tabular-nums text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                    {count}
                                </span>
                            )}
                        </h3>
                        {description && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{description}</p>}
                    </div>
                    {action && <div className="shrink-0">{action}</div>}
                </header>
            )}
            <div className={flush ? '' : `px-5 pb-5 ${hasHeader ? 'pt-3' : 'pt-5'}`}>{children}</div>
        </section>
    );
}

export function ShowSideCard({ icon, title, description = null, action = null, children }) {
    return (
        <ShowSection title={title} icon={icon} description={description} action={action}>
            {children}
        </ShowSection>
    );
}

/**
 * Corpo principal + coluna lateral (resumo, vínculos, prazos). Em telas estreitas a lateral desce.
 */
export function ShowLayout({ aside = null, children }) {
    if (!aside) {
        return <div className="space-y-5">{children}</div>;
    }

    return (
        <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
            <div className="min-w-0 space-y-5">{children}</div>
            <aside className="min-w-0 space-y-5 lg:sticky lg:top-4">{aside}</aside>
        </div>
    );
}

/**
 * Lista rótulo → valor alinhada (bom para a coluna lateral).
 *
 * @param {{ items: { label: string, value: any, emphasize?: boolean, className?: string }[] }} props
 */
export function ShowSummaryList({ items = [] }) {
    const rows = items.filter(Boolean);

    return (
        <dl className="divide-y divide-gray-100 dark:divide-gray-800">
            {rows.map((row) => (
                <div key={row.label} className="flex items-baseline justify-between gap-3 py-2 first:pt-0 last:pb-0">
                    <dt className="text-sm text-gray-500 dark:text-gray-400">{row.label}</dt>
                    <dd
                        className={`min-w-0 text-right text-sm tabular-nums ${
                            row.className ?? (row.emphasize ? 'font-semibold text-gray-950 dark:text-white' : 'font-medium text-gray-800 dark:text-gray-200')
                        }`}
                    >
                        {row.value ?? '—'}
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/**
 * Tabela padrão das telas de detalhe (itens, parcelas, movimentos). Use dentro de `ShowSection flush`.
 *
 * @param {{
 *   columns: { key: string, label: string, align?: 'start'|'end'|'center', className?: string, render?: (row: any) => any }[],
 *   rows: any[],
 *   getKey?: (row: any, index: number) => string,
 *   footer?: any,
 *   empty?: string,
 * }} props
 */
export function ShowTable({ columns = [], rows = [], getKey = (row, index) => row?.id ?? index, footer = null, empty = 'Nada por aqui ainda.' }) {
    if (!rows.length) {
        return <ShowEmpty title={empty} />;
    }

    const alignClass = (align) => (align === 'end' ? 'text-right' : align === 'center' ? 'text-center' : 'text-left');

    return (
        <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
                <thead>
                    <tr className="bg-gray-50/80 dark:bg-gray-800/40">
                        {columns.map((column) => (
                            <th
                                key={column.key}
                                scope="col"
                                className={`whitespace-nowrap px-5 py-2.5 text-xs font-medium text-gray-500 dark:text-gray-400 ${alignClass(column.align)}`}
                            >
                                {column.label}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                    {rows.map((row, index) => (
                        <tr key={getKey(row, index)} className="transition-colors hover:bg-gray-50/60 dark:hover:bg-gray-800/30">
                            {columns.map((column) => (
                                <td
                                    key={column.key}
                                    className={`px-5 py-3 text-gray-800 dark:text-gray-200 ${alignClass(column.align)} ${column.align === 'end' ? 'tabular-nums' : ''} ${column.className ?? ''}`}
                                >
                                    {column.render ? column.render(row) : (row?.[column.key] ?? '—')}
                                </td>
                            ))}
                        </tr>
                    ))}
                </tbody>
                {footer && (
                    <tfoot className="border-t border-gray-200 bg-gray-50/60 dark:border-gray-800 dark:bg-gray-800/30">
                        {footer}
                    </tfoot>
                )}
            </table>
        </div>
    );
}

export function ShowEmpty({ icon = 'inbox', title, description = null, action = null }) {
    return (
        <div className="flex flex-col items-center justify-center gap-2 px-5 py-8 text-center">
            <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400 dark:bg-gray-800 dark:text-gray-500">
                <Icon name={icon} className="text-sm" />
            </span>
            <p className="text-sm font-medium text-gray-700 dark:text-gray-300">{title}</p>
            {description && <p className="max-w-sm text-xs text-gray-500 dark:text-gray-400">{description}</p>}
            {action}
        </div>
    );
}

const TIMELINE_TONES = {
    neutral: 'bg-gray-100 text-gray-500 ring-white dark:bg-gray-800 dark:text-gray-400 dark:ring-gray-900',
    positive: 'bg-emerald-100 text-emerald-600 ring-white dark:bg-emerald-950 dark:text-emerald-300 dark:ring-gray-900',
    warning: 'bg-amber-100 text-amber-600 ring-white dark:bg-amber-950 dark:text-amber-300 dark:ring-gray-900',
    danger: 'bg-rose-100 text-rose-600 ring-white dark:bg-rose-950 dark:text-rose-300 dark:ring-gray-900',
    accent: 'bg-indigo-100 text-indigo-600 ring-white dark:bg-indigo-950 dark:text-indigo-300 dark:ring-gray-900',
};

/**
 * Linha do tempo vertical (eventos, ocorrências, histórico).
 *
 * @param {{ items: { key: string, title: any, description?: any, time?: string, icon?: string, tone?: string }[] }} props
 */
export function ShowTimeline({ items = [] }) {
    const rows = items.filter(Boolean);

    return (
        <ol className="relative space-y-4">
            {rows.map((item, index) => (
                <li key={item.key} className="relative flex gap-3">
                    {index < rows.length - 1 && (
                        <span className="absolute left-[13px] top-7 h-[calc(100%-0.25rem)] w-px bg-gray-200 dark:bg-gray-800" aria-hidden="true" />
                    )}
                    <span className={`relative flex h-7 w-7 shrink-0 items-center justify-center rounded-full ring-4 ${TIMELINE_TONES[item.tone] ?? TIMELINE_TONES.neutral}`}>
                        <Icon name={item.icon ?? 'circle'} className={item.icon ? 'text-[11px]' : 'text-[6px]'} />
                    </span>
                    <div className="min-w-0 flex-1 pt-0.5">
                        <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5">
                            <p className="text-sm font-medium text-gray-900 dark:text-gray-100">{item.title}</p>
                            {item.time && <time className="text-xs tabular-nums text-gray-500 dark:text-gray-400">{item.time}</time>}
                        </div>
                        {item.description && <div className="mt-0.5 text-sm text-gray-600 dark:text-gray-300">{item.description}</div>}
                    </div>
                </li>
            ))}
        </ol>
    );
}

/**
 * Aviso dentro da tela de detalhe (bloqueio, pendência, orientação).
 */
export function ShowNotice({ tone = 'warning', icon = null, title = null, children, action = null }) {
    const tones = {
        warning: { box: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/40 dark:text-amber-100', icon: 'text-amber-500', fallback: 'triangle-exclamation' },
        info: { box: 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900/50 dark:bg-sky-950/40 dark:text-sky-100', icon: 'text-sky-500', fallback: 'circle-info' },
        danger: { box: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900/50 dark:bg-rose-950/40 dark:text-rose-100', icon: 'text-rose-500', fallback: 'circle-exclamation' },
        positive: { box: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/40 dark:text-emerald-100', icon: 'text-emerald-500', fallback: 'circle-check' },
    };
    const visual = tones[tone] ?? tones.warning;

    return (
        <div role={tone === 'danger' ? 'alert' : 'status'} className={`flex items-start gap-3 rounded-2xl border px-4 py-3 text-sm ${visual.box}`}>
            <Icon name={icon ?? visual.fallback} className={`mt-0.5 shrink-0 ${visual.icon}`} />
            <div className="min-w-0 flex-1">
                {title && <p className="font-semibold">{title}</p>}
                <div className={title ? 'mt-0.5' : undefined}>{children}</div>
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </div>
    );
}

/**
 * Etapas de um fluxo (andamento físico, ciclo do documento). Cada etapa: done | current | pending.
 *
 * @param {{ steps: { key: string, label: string, state: 'done'|'current'|'pending', value?: any }[] }} props
 */
export function ShowStepper({ steps = [] }) {
    const node = {
        done: 'bg-emerald-500 text-white ring-emerald-100 dark:ring-emerald-950',
        current: 'bg-indigo-600 text-white ring-indigo-100 dark:ring-indigo-950',
        pending: 'bg-white text-gray-400 ring-gray-100 border border-gray-200 dark:bg-gray-900 dark:border-gray-700 dark:ring-gray-800',
    };
    const label = {
        done: 'text-gray-900 dark:text-gray-100',
        current: 'text-indigo-700 dark:text-indigo-300',
        pending: 'text-gray-500 dark:text-gray-400',
    };

    return (
        <ol className="flex w-full items-start">
            {steps.map((step, index) => {
                const nextDone = steps[index + 1] && step.state === 'done';

                return (
                    <li key={step.key} className="relative flex min-w-0 flex-1 flex-col items-center text-center">
                        {index < steps.length - 1 && (
                            <span
                                className={`absolute left-1/2 top-4 h-0.5 w-full ${nextDone ? 'bg-emerald-400 dark:bg-emerald-600' : 'bg-gray-200 dark:bg-gray-700'}`}
                                aria-hidden="true"
                            />
                        )}
                        <span className={`relative z-10 flex h-8 w-8 items-center justify-center rounded-full text-xs font-semibold ring-4 ${node[step.state] ?? node.pending}`}>
                            {step.state === 'done' ? <Icon name="check" className="text-[11px]" /> : index + 1}
                        </span>
                        <span className={`mt-2 px-1 text-xs font-medium ${label[step.state] ?? label.pending}`}>{step.label}</span>
                        {step.value !== undefined && step.value !== null && (
                            <span className="mt-0.5 text-sm font-semibold tabular-nums text-gray-900 dark:text-gray-100">{step.value}</span>
                        )}
                    </li>
                );
            })}
        </ol>
    );
}
