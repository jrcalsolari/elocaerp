import { MiniChart, SparkBars } from '@/Components/Cockpit/CockpitMiniCharts';
import { formatMoney } from '@/utils/money';

const periods = [
    { id: '7d', label: '7 dias' },
    { id: '30d', label: '30 dias' },
    { id: '12m', label: '12 meses' },
];

const tones = {
    emerald: {
        icon: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
        wash: 'bg-emerald-50/80 dark:bg-emerald-950/30',
        spark: '#34d399',
    },
    blue: {
        icon: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-300',
        wash: 'bg-blue-50/80 dark:bg-blue-950/30',
        spark: '#60a5fa',
    },
    amber: {
        icon: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300',
        wash: 'bg-amber-50/80 dark:bg-amber-950/30',
        spark: '#fbbf24',
    },
    rose: {
        icon: 'bg-rose-100 text-rose-500 dark:bg-rose-950 dark:text-rose-300',
        wash: 'bg-rose-50/80 dark:bg-rose-950/30',
        spark: '#fb7185',
    },
    violet: {
        icon: 'bg-violet-100 text-violet-600 dark:bg-violet-950 dark:text-violet-300',
        wash: 'bg-violet-50/80 dark:bg-violet-950/30',
        spark: '#a78bfa',
    },
    sky: {
        icon: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300',
        wash: 'bg-sky-50/80 dark:bg-sky-950/30',
        spark: '#38bdf8',
    },
};

function capitalize(value) {
    if (!value) {
        return '';
    }

    return value.charAt(0).toUpperCase() + value.slice(1);
}

function formatStat(stat) {
    if (stat.format === 'money') {
        return formatMoney(stat.value ?? 0);
    }

    if (stat.format === 'percent') {
        return `${Number(stat.value ?? 0).toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`;
    }

    if (stat.format === 'text') {
        return stat.value ?? '—';
    }

    return Number(stat.value ?? 0).toLocaleString('pt-BR');
}

function Delta({ value }) {
    if (value == null || Number.isNaN(Number(value))) {
        return null;
    }

    const number = Number(value);

    if (number === 0) {
        return <span className="text-xs font-medium text-slate-400">0%</span>;
    }

    const up = number > 0;

    return (
        <span className={`inline-flex items-center gap-1 text-xs font-semibold ${up ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'}`}>
            <i className={`fa-solid fa-arrow-${up ? 'up' : 'down'} text-[9px]`} aria-hidden />
            {up ? '+' : ''}
            {number.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}
            %
        </span>
    );
}

function IconBadge({ icon, tone = 'blue', size = 'md' }) {
    const palette = tones[tone] ?? tones.blue;
    const box = size === 'sm' ? 'h-8 w-8 rounded-full text-xs' : 'h-10 w-10 rounded-full text-sm';

    return (
        <span className={`inline-flex shrink-0 items-center justify-center ${box} ${palette.icon}`}>
            <i className={`fa-solid fa-${icon}`} aria-hidden />
        </span>
    );
}

export function CockpitOverviewHeader({
    title = 'Cockpit',
    subtitle = 'Acompanhe a operação por módulo e identifique rapidamente o que precisa de atenção.',
    monthLabel,
    period = '30d',
    showPeriod = false,
    onPeriodChange,
    onRefresh,
    refreshing = false,
    connected = false,
    enabled = false,
    updatedLabel = null,
}) {
    const fallback = capitalize(new Date().toLocaleDateString('pt-BR', { month: 'long', year: 'numeric' }));

    return (
        <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div className="min-w-0">
                <h1 className="text-[1.65rem] font-semibold tracking-tight text-slate-900 dark:text-white">
                    {title}
                </h1>
                <p className="mt-1 max-w-2xl text-sm text-slate-500 dark:text-slate-400">
                    {subtitle}
                </p>
                <p className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-400">
                    {enabled && (
                        <span className="inline-flex items-center gap-1.5">
                            <span className={`h-1.5 w-1.5 rounded-full ${connected ? 'bg-emerald-500' : 'bg-slate-300'}`} />
                            {connected ? 'Tempo real' : 'Offline'}
                        </span>
                    )}
                    {updatedLabel && <span>Atualizado {updatedLabel}</span>}
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2 lg:justify-end">
                <span className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 text-sm font-medium text-slate-700 shadow-sm dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                    <i className="fa-solid fa-calendar text-slate-400" aria-hidden />
                    {capitalize(monthLabel) || fallback}
                </span>
                <div className="inline-flex h-10 items-center rounded-xl border border-slate-200 bg-white p-1 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    {showPeriod && periods.map((item) => {
                        const active = item.id === period;

                        return (
                            <button
                                key={item.id}
                                type="button"
                                onClick={() => onPeriodChange?.(item.id)}
                                className={`rounded-lg px-3 py-1.5 text-sm font-medium transition ${
                                    active
                                        ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900'
                                        : 'text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white'
                                }`}
                            >
                                {item.label}
                            </button>
                        );
                    })}
                    <button
                        type="button"
                        onClick={onRefresh}
                        disabled={refreshing}
                        title="Atualizar"
                        className="ml-1 inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-700 disabled:opacity-60 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                    >
                        <i className={`fa-solid fa-rotate ${refreshing ? 'fa-spin' : ''}`} aria-hidden />
                        <span className="sr-only">Atualizar</span>
                    </button>
                </div>
            </div>
        </div>
    );
}

function KpiCard({ kpi, comparisonLabel, onClick }) {
    const palette = tones[kpi.tone] ?? tones.blue;
    const clickable = Boolean(kpi.drilldownScope && onClick);
    const className = 'flex items-center justify-between gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 text-left shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none';

    const content = (
        <>
            <div className="min-w-0">
                <div className="flex items-center gap-2.5">
                    <IconBadge icon={kpi.icon} tone={kpi.tone} />
                    <p className="line-clamp-2 text-sm font-medium leading-snug text-slate-500 dark:text-slate-400">{kpi.label}</p>
                </div>
                <p className="mt-3 text-[1.65rem] font-semibold leading-none tracking-tight text-slate-900 tabular-nums dark:text-white">
                    {formatStat(kpi)}
                </p>
                <div className="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                    <Delta value={kpi.delta} />
                    {kpi.delta != null && comparisonLabel && (
                        <span className="text-xs text-slate-400">{comparisonLabel}</span>
                    )}
                    {kpi.hint && <span className="text-xs text-slate-400">{kpi.hint}</span>}
                </div>
            </div>
            <SparkBars values={kpi.sparkline} color={palette.spark} />
        </>
    );

    if (!clickable) {
        return <div className={className}>{content}</div>;
    }

    return (
        <button type="button" className={`${className} transition hover:-translate-y-0.5 hover:shadow-md`} onClick={(event) => onClick(kpi, event)}>
            {content}
        </button>
    );
}

function ModuleCard({ module, onOpenModule, onWidgetClick }) {
    const stats = module.stats ?? [];

    return (
        <section className="flex flex-col rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <div className="flex items-start justify-between gap-3">
                <div className="flex min-w-0 items-start gap-3">
                    <IconBadge icon={module.icon} tone={module.tone} />
                    <div className="min-w-0">
                        <h2 className="text-sm font-semibold text-slate-900 dark:text-white">{module.title}</h2>
                        {module.subtitle && (
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{module.subtitle}</p>
                        )}
                    </div>
                </div>
                {module.tabId && (
                    <button
                        type="button"
                        onClick={() => onOpenModule?.(module.tabId)}
                        className="shrink-0 text-xs font-semibold text-blue-600 hover:text-blue-700 dark:text-blue-400"
                    >
                        Ver módulo →
                    </button>
                )}
            </div>

            {stats.length > 0 && (
            <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-3">
                {stats.map((stat) => {
                    const clickable = Boolean(stat.drilldownScope && onWidgetClick);
                    const body = (
                        <>
                            <p className="text-sm font-semibold leading-tight tabular-nums tracking-tight text-slate-900 dark:text-white">{formatStat(stat)}</p>
                            <p className="mt-0.5 text-[11px] leading-snug text-slate-500 dark:text-slate-400">{stat.label}</p>
                            {(stat.delta != null || stat.hint) && (
                                <div className="mt-1">
                                    <Delta value={stat.delta} />
                                    {stat.hint && <p className="text-[10px] text-slate-400">{stat.hint}</p>}
                                </div>
                            )}
                        </>
                    );

                    if (!clickable) {
                        return <div key={stat.label} className="min-w-0">{body}</div>;
                    }

                    return (
                        <button
                            key={stat.label}
                            type="button"
                            className="min-w-0 rounded-lg text-left transition hover:bg-slate-50 dark:hover:bg-slate-800/60"
                            onClick={(event) => onWidgetClick(stat, event)}
                        >
                            {body}
                        </button>
                    );
                })}
            </div>
            )}

            {module.chart && (
                <div className={stats.length > 0 ? 'mt-4 border-t border-slate-100 pt-3 dark:border-slate-800' : 'mt-4'}>
                    <MiniChart chart={module.chart} />
                </div>
            )}
        </section>
    );
}

export default function CockpitOverview({ overview, onOpenModule, onWidgetClick }) {
    const alerts = overview?.alerts ?? [];
    const highlights = overview?.summary?.highlights ?? [];
    const bullets = overview?.summary?.bullets ?? [];
    const kpiCount = overview?.kpis?.length ?? 0;
    const kpiGrid = kpiCount >= 4
        ? 'sm:grid-cols-2 lg:grid-cols-4'
        : kpiCount === 3
            ? 'sm:grid-cols-2 lg:grid-cols-3'
            : 'sm:grid-cols-2';

    return (
        <div className="space-y-4">
            <div className={`grid gap-4 ${kpiGrid}`}>
                {(overview?.kpis ?? []).map((kpi) => (
                    <KpiCard
                        key={kpi.key}
                        kpi={kpi}
                        comparisonLabel={overview?.comparisonLabel}
                        onClick={onWidgetClick}
                    />
                ))}
            </div>

            <div className="grid gap-4 lg:grid-cols-3">
                {(overview?.modules ?? []).map((module) => (
                    <ModuleCard
                        key={module.id}
                        module={module}
                        onOpenModule={onOpenModule}
                        onWidgetClick={onWidgetClick}
                    />
                ))}
            </div>

            <div className="grid gap-4 lg:grid-cols-5">
                <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 lg:col-span-2 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
                    <div className="flex items-start justify-between gap-3">
                        <div className="flex items-start gap-3">
                            <IconBadge icon="triangle-exclamation" tone="rose" />
                            <div>
                                <h2 className="text-sm font-semibold text-slate-900 dark:text-white">{overview?.alertsTitle ?? 'Alertas por módulo'}</h2>
                                <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Eventos que precisam da sua atenção.</p>
                            </div>
                        </div>
                    </div>

                    <div className="mt-4 space-y-2">
                        {alerts.length === 0 && (
                            <p className="rounded-xl bg-slate-50 px-3 py-4 text-sm text-slate-500 dark:bg-slate-800/60 dark:text-slate-400">
                                Nenhum evento pedindo atenção agora.
                            </p>
                        )}
                        {alerts.map((alert) => {
                            const palette = tones[alert.tone] ?? tones.blue;
                            const className = `flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left ${palette.wash}`;
                            const body = (
                                <>
                                    <IconBadge icon={alert.icon} tone={alert.tone} size="sm" />
                                    <span className="min-w-0 flex-1">
                                        <span className="block text-sm font-semibold text-slate-800 dark:text-slate-100">{alert.module}</span>
                                        <span className="block truncate text-xs text-slate-500 dark:text-slate-400">{alert.message}</span>
                                    </span>
                                    <span className={`rounded-full px-2.5 py-1 text-[11px] font-semibold ${
                                        alert.severity === 'alta'
                                            ? 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-200'
                                            : 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-200'
                                    }`}
                                    >
                                        {alert.severity === 'alta' ? 'Alta' : 'Média'}
                                    </span>
                                </>
                            );

                            if (!alert.drilldownScope || !onWidgetClick) {
                                return <div key={alert.id} className={className}>{body}</div>;
                            }

                            return (
                                <button key={alert.id} type="button" className={`${className} transition hover:brightness-[0.98]`} onClick={(event) => onWidgetClick(alert, event)}>
                                    {body}
                                </button>
                            );
                        })}
                    </div>
                </section>

                <section className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 lg:col-span-3 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
                    <div className="flex items-start gap-3">
                        <IconBadge icon="chart-column" tone="blue" />
                        <div>
                            <h2 className="text-sm font-semibold text-slate-900 dark:text-white">Resumo executivo</h2>
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Principais sinais da operação neste período.</p>
                        </div>
                    </div>

                    <div className="mt-4 grid gap-3 sm:grid-cols-3">
                        {highlights.map((item) => {
                            const palette = tones[item.tone] ?? tones.blue;

                            return (
                                <div key={item.id} className={`rounded-xl px-3 py-3 ${palette.wash}`}>
                                    <div className="flex items-center gap-2">
                                        <span className={`inline-flex h-6 w-6 items-center justify-center rounded-full text-[11px] ${palette.icon}`}>
                                            <i className={`fa-solid fa-${item.icon}`} aria-hidden />
                                        </span>
                                        <p className="text-[11px] font-medium text-slate-500 dark:text-slate-400">{item.label}</p>
                                    </div>
                                    <p className="mt-2 text-sm font-semibold text-slate-900 dark:text-white">{item.title}</p>
                                    <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{item.detail}</p>
                                </div>
                            );
                        })}
                    </div>

                    {bullets.length > 0 && (
                        <div className="mt-4 rounded-xl border border-slate-100 px-3 py-3 dark:border-slate-800">
                            <p className="flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200">
                                <i className="fa-solid fa-circle-info text-blue-500" aria-hidden />
                                Destaques do período
                            </p>
                            <ul className="mt-2 space-y-1.5">
                                {bullets.map((bullet) => (
                                    <li key={bullet} className="flex gap-2 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
                                        <span className="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-slate-300" />
                                        <span>{bullet}</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </section>
            </div>
        </div>
    );
}
