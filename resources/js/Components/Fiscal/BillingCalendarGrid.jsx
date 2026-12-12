import CompactFormModal from '@/Components/CompactFormModal';
import { toCalendarDateInput } from '@/utils/datetime';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { billingCycleStatusLabels, billingCycleStatusTones } from '@/config/constants';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';

const formatMonthLabel = (month) => {
    const [year, monthNumber] = month.split('-').map(Number);
    const label = new Date(year, monthNumber - 1, 1).toLocaleDateString('pt-BR', {
        month: 'long',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
};

const formatShortDate = (value) => {
    if (!value) {
        return '—';
    }

    return new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: 'short',
    });
};

const formatDayLabel = (value) => {
    if (!value) {
        return '';
    }

    return new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
};

const weekdayLabels = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

const legendItems = [
    { key: 'generate', label: 'Gerar fatura', dot: 'bg-amber-400', ring: 'ring-amber-400/30' },
    { key: 'due', label: 'Vencimento', dot: 'bg-indigo-400', ring: 'ring-indigo-400/30' },
    { key: 'invoiced', label: 'Faturado', dot: 'bg-emerald-400', ring: 'ring-emerald-400/30' },
    { key: 'blocked', label: 'Bloqueado', dot: 'bg-rose-400', ring: 'ring-rose-400/30' },
    { key: 'cancelled', label: 'Cancelado', dot: 'bg-gray-400', ring: 'ring-gray-400/30' },
];

function resolveItemStatus(item) {
    if (item.status === 'invoiced') {
        return 'invoiced';
    }

    if (item.status === 'cancelled' || item.document_status === 'cancelled') {
        return 'cancelled';
    }

    return item.status || 'pending';
}

function isBillableItem(item) {
    return item.status === 'pending' && item.billable !== false;
}

function StatCard({ icon, label, value, tone }) {
    const tones = {
        amber: 'from-amber-500/10 to-orange-500/5 border-amber-200/80 text-amber-700 dark:border-amber-800/60 dark:text-amber-300',
        indigo: 'from-indigo-500/10 to-violet-500/5 border-indigo-200/80 text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-300',
        emerald: 'from-emerald-500/10 to-teal-500/5 border-emerald-200/80 text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-300',
        gray: 'from-gray-500/10 to-slate-500/5 border-gray-200/80 text-gray-700 dark:border-gray-700 dark:text-gray-300',
        slate: 'from-slate-500/10 to-gray-500/5 border-gray-200/80 text-gray-700 dark:border-gray-700 dark:text-gray-300',
    };

    return (
        <div className={`rounded-xl border bg-gradient-to-br px-3 py-2 ${tones[tone] ?? tones.slate}`}>
            <div className="flex items-center gap-2">
                <span className="flex h-7 w-7 items-center justify-center rounded-lg bg-white/70 shadow-sm dark:bg-gray-900/50">
                    <Icon name={icon} className="text-[11px] opacity-80" />
                </span>
                <div className="min-w-0">
                    <p className="text-[10px] font-medium uppercase tracking-wide opacity-70">{label}</p>
                    <p className="text-base font-semibold tabular-nums leading-tight">{value}</p>
                </div>
            </div>
        </div>
    );
}

function DayCell({ day, isSelected, isToday, isWeekend, onSelect, compact = false }) {
    const busy = day.generate_count > 0 || day.due_count > 0 || day.invoiced_count > 0 || day.blocked_count > 0 || day.cancelled_count > 0;
    const cellMinHeight = compact ? 'min-h-[4.5rem] h-full' : 'min-h-[4.25rem]';
    const cellPadding = compact ? 'p-2' : 'p-1.5';
    const daySize = compact ? 'h-8 w-8 text-sm' : 'h-6 w-6 text-xs';
    const badgeClass = compact
        ? 'inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[10px] font-medium'
        : 'inline-flex items-center gap-0.5 rounded-full px-1.5 py-0.5 text-[9px] font-medium';
    const dotSize = compact ? 'h-1.5 w-1.5' : 'h-1 w-1';

    let surface = 'border-gray-100/80 bg-white/60 hover:border-indigo-200 hover:bg-indigo-50/40 dark:border-gray-800/80 dark:bg-gray-900/40 dark:hover:border-indigo-800 dark:hover:bg-indigo-950/20';

    if (day.generate_count > 0) {
        surface = 'border-amber-200/80 bg-gradient-to-br from-amber-50/90 to-orange-50/30 dark:border-amber-900/50 dark:from-amber-950/40 dark:to-orange-950/20';
    } else if (day.due_count > 0) {
        surface = 'border-indigo-200/80 bg-gradient-to-br from-indigo-50/80 to-violet-50/30 dark:border-indigo-900/50 dark:from-indigo-950/40 dark:to-violet-950/20';
    } else if (day.invoiced_count > 0) {
        surface = 'border-emerald-200/80 bg-gradient-to-br from-emerald-50/90 to-teal-50/40 dark:border-emerald-900/50 dark:from-emerald-950/40 dark:to-teal-950/20';
    } else if (day.blocked_count > 0) {
        surface = 'border-rose-200/80 bg-gradient-to-br from-rose-50/90 to-orange-50/30 dark:border-rose-900/50 dark:from-rose-950/40 dark:to-orange-950/20';
    } else if (day.cancelled_count > 0) {
        surface = 'border-gray-200/80 bg-gradient-to-br from-gray-50/90 to-slate-50/40 dark:border-gray-700/50 dark:from-gray-950/40 dark:to-slate-950/20';
    } else if (isWeekend) {
        surface = 'border-gray-100/60 bg-gray-50/50 dark:border-gray-800/60 dark:bg-gray-950/30';
    }

    return (
        <button
            type="button"
            onClick={() => onSelect(day.date)}
            className={[
                'group relative flex flex-col rounded-xl border text-left transition duration-200',
                cellPadding,
                cellMinHeight,
                'focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/60',
                surface,
                isSelected ? 'ring-2 ring-indigo-500/70 ring-offset-1 ring-offset-white dark:ring-offset-gray-900' : '',
                isToday && !isSelected ? 'shadow-sm shadow-indigo-500/10' : '',
            ].join(' ')}
            title={busy
                ? [
                    day.generate_count > 0 ? pluralizePt(day.generate_count, 'a gerar', 'a gerar') : null,
                    day.due_count > 0 ? pluralizePt(day.due_count, 'a vencer', 'a vencer') : null,
                    day.invoiced_count > 0 ? pluralizePt(day.invoiced_count, 'faturado', 'faturados') : null,
                    day.blocked_count > 0 ? pluralizePt(day.blocked_count, 'bloqueado', 'bloqueados') : null,
                    day.cancelled_count > 0 ? pluralizePt(day.cancelled_count, 'cancelado', 'cancelados') : null,
                ].filter(Boolean).join(' · ')
                : 'Sem eventos'}
        >
            <span
                className={[
                    'inline-flex items-center justify-center rounded-full font-semibold tabular-nums',
                    daySize,
                    isToday
                        ? 'bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-sm'
                        : 'text-gray-700 group-hover:text-indigo-700 dark:text-gray-200 dark:group-hover:text-indigo-300',
                ].join(' ')}
            >
                {Number(day.date.slice(-2))}
            </span>

            <div className="mt-auto flex flex-wrap gap-1 pt-1">
                {day.generate_count > 0 && (
                    <span
                        className={`${badgeClass} bg-amber-500/15 text-amber-800 dark:text-amber-200`}
                        title={`${day.generate_count} a gerar`}
                    >
                        <span className={`${dotSize} rounded-full bg-amber-500`} />
                        {day.generate_count}
                    </span>
                )}
                {day.due_count > 0 && (
                    <span
                        className={`${badgeClass} bg-indigo-500/15 text-indigo-800 dark:text-indigo-200`}
                        title={`${day.due_count} a vencer`}
                    >
                        <span className={`${dotSize} rounded-full bg-indigo-500`} />
                        {day.due_count}
                    </span>
                )}
                {day.invoiced_count > 0 && (
                    <span
                        className={`${badgeClass} bg-emerald-500/15 text-emerald-800 dark:text-emerald-200`}
                        title={pluralizePt(day.invoiced_count, 'faturado', 'faturados')}
                    >
                        <span className={`${dotSize} rounded-full bg-emerald-500`} />
                        {day.invoiced_count}
                    </span>
                )}
                {day.blocked_count > 0 && (
                    <span
                        className={`${badgeClass} bg-rose-500/15 text-rose-800 dark:text-rose-200`}
                        title={pluralizePt(day.blocked_count, 'bloqueado', 'bloqueados')}
                    >
                        <span className={`${dotSize} rounded-full bg-rose-500`} />
                        {day.blocked_count}
                    </span>
                )}
                {day.cancelled_count > 0 && (
                    <span
                        className={`${badgeClass} bg-gray-500/15 text-gray-700 dark:text-gray-300`}
                        title={pluralizePt(day.cancelled_count, 'cancelado', 'cancelados')}
                    >
                        <span className={`${dotSize} rounded-full bg-gray-500`} />
                        {day.cancelled_count}
                    </span>
                )}
            </div>
        </button>
    );
}

function EventCard({ item, onGenerate, onShowCycle, onOpenRental, canInvoice = false }) {
    const status = resolveItemStatus(item);
    const catalog = useStatusCatalog('billing_cycle');
    const labels = { ...billingCycleStatusLabels, ...(catalog.labels ?? {}) };
    const tones = { ...billingCycleStatusTones, ...(catalog.tones ?? {}) };

    return (
        <article className="rounded-xl border border-gray-200/80 bg-white/80 p-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/60">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <button
                        type="button"
                        className="text-left font-semibold text-gray-900 hover:text-indigo-600 dark:text-gray-100 dark:hover:text-indigo-400"
                        onClick={() => onShowCycle?.(item)}
                    >
                        {item.document_number || 'Locação'}
                    </button>
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        Ciclo {item.cycle_number}
                        {item.customer_name ? ` · ${item.customer_name}` : ''}
                    </p>
                    {item.branch_name && (
                        <p className="text-[11px] text-gray-400">{item.branch_name}</p>
                    )}
                </div>
                <StatusBadge
                    value={status}
                    labels={{
                        ...labels,
                        cancelled: item.status === 'cancelled' ? labels.cancelled : 'Locação cancelada',
                    }}
                    tones={tones}
                />
            </div>

            <dl className="mt-3 grid grid-cols-2 gap-2 text-[11px] sm:grid-cols-4">
                <div className="rounded-lg bg-gray-50 px-2 py-1.5 dark:bg-gray-800/60">
                    <dt className="text-gray-400">Gerar</dt>
                    <dd className="font-medium text-gray-800 dark:text-gray-200">{formatShortDate(item.generate_date)}</dd>
                </div>
                <div className="rounded-lg bg-gray-50 px-2 py-1.5 dark:bg-gray-800/60">
                    <dt className="text-gray-400">Vence</dt>
                    <dd className="font-medium text-gray-800 dark:text-gray-200">{formatShortDate(item.due_date)}</dd>
                </div>
                <div className="rounded-lg bg-gray-50 px-2 py-1.5 dark:bg-gray-800/60">
                    <dt className="text-gray-400">Período</dt>
                    <dd className="font-medium text-gray-800 dark:text-gray-200">
                        {formatShortDate(item.period_start)} — {formatShortDate(item.period_end)}
                    </dd>
                </div>
                <div className="rounded-lg bg-indigo-50/80 px-2 py-1.5 dark:bg-indigo-950/30">
                    <dt className="text-indigo-400">Valor</dt>
                    <dd className="font-semibold tabular-nums text-indigo-900 dark:text-indigo-100">{formatMoney(item.amount)}</dd>
                </div>
            </dl>

            {item.blocking_reason && !item.billable && (
                <p className="mt-2 text-[11px] text-amber-700 dark:text-amber-300">{item.blocking_reason}</p>
            )}

            <div className="mt-3 flex flex-wrap justify-end gap-2">
                <SecondaryButton type="button" className="!py-1.5 !text-xs" onClick={() => onShowCycle?.(item)}>
                    Detalhe
                </SecondaryButton>
                {item.document_id && (
                    <SecondaryButton type="button" className="!py-1.5 !text-xs" onClick={() => onOpenRental?.(item.document_id)}>
                        Locação
                    </SecondaryButton>
                )}
                {canInvoice && isBillableItem(item) && (
                    <PrimaryButton
                        type="button"
                        className="!py-1.5 !text-xs"
                        onClick={() => (onGenerate ? onGenerate(item) : router.post(route('fiscal.billing.generate', item.id), {}, { preserveScroll: true }))}
                    >
                        Faturar
                    </PrimaryButton>
                )}
            </div>
        </article>
    );
}

export default function BillingCalendarGrid({
    calendar,
    onMonthChange,
    processingMonth = false,
    focusDate = null,
    onGenerate,
    onShowCycle,
    onOpenRental,
    canInvoice = false,
    compact = false,
}) {
    const today = useMemo(() => toCalendarDateInput(), []);
    const [modalDate, setModalDate] = useState(null);

    useEffect(() => {
        if (focusDate) {
            setModalDate(focusDate);
        }
    }, [focusDate]);

    const monthStats = useMemo(() => {
        const items = calendar?.items ?? [];
        const days = calendar?.days ?? [];

        return {
            generate: days.reduce((sum, day) => sum + (day.generate_count ?? 0), 0),
            due: days.reduce((sum, day) => sum + (day.due_count ?? 0), 0),
            invoiced: days.reduce((sum, day) => sum + (day.invoiced_count ?? 0), 0),
            cancelled: days.reduce((sum, day) => sum + (day.cancelled_count ?? 0), 0),
            totalAmount: items.reduce((sum, item) => sum + (item.amount ?? 0), 0),
        };
    }, [calendar?.days, calendar?.items]);

    const itemsByDate = useMemo(() => {
        const map = new Map();

        (calendar?.items ?? []).forEach((item) => {
            [item.generate_date, item.due_date].filter(Boolean).forEach((date) => {
                if (!map.has(date)) {
                    map.set(date, []);
                }

                if (!map.get(date).some((existing) => existing.id === item.id)) {
                    map.get(date).push(item);
                }
            });
        });

        return map;
    }, [calendar?.items]);

    const modalItems = modalDate ? (itemsByDate.get(modalDate) ?? []) : [];

    if (!calendar?.days?.length) {
        return null;
    }

    const firstWeekday = new Date(`${calendar.month}-01T12:00:00`).getDay();
    const blanks = Array.from({ length: firstWeekday }, (_, i) => `blank-${i}`);

    const shiftMonth = (delta) => {
        const [year, month] = calendar.month.split('-').map(Number);
        const date = new Date(year, month - 1 + delta, 1);
        const next = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
        setModalDate(null);
        onMonthChange?.(next);
    };

    const dayLabel = formatDayLabel(modalDate);
    const modalSubtitle = modalDate
        ? (modalItems.length === 1
            ? '1 ciclo neste dia'
            : `${modalItems.length} ciclos neste dia`)
        : null;

    const blankCellClass = compact ? 'min-h-[4.5rem] h-full rounded-xl bg-transparent' : 'min-h-[4.25rem] rounded-xl bg-transparent';

    const handleShowCycle = (item) => {
        setModalDate(null);
        window.setTimeout(() => onShowCycle?.(item), 0);
    };

    return (
        <>
            <div className={compact ? 'flex min-h-0 flex-1 flex-col' : 'p-5'}>
                <div className="flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-gradient-to-b from-white via-white to-indigo-50/30 shadow-sm dark:border-gray-700/80 dark:from-gray-900 dark:via-gray-900 dark:to-indigo-950/20">
                    <div className="h-0.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400" />

                    <div className={`border-b border-gray-200/70 dark:border-gray-700/70 ${compact ? 'px-4 py-2.5' : 'px-4 py-3'}`}>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {compact ? (
                                <div className="flex min-w-0 items-center gap-2">
                                    <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm">
                                        <Icon name="calendar-days" className="text-xs" />
                                    </span>
                                    <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        Calendário
                                    </h2>
                                </div>
                            ) : (
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm">
                                        <Icon name="calendar-days" className="text-sm" />
                                    </span>
                                    <div>
                                        <h2 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                            Calendário de faturamento
                                        </h2>
                                        <p className="text-xs text-gray-500 dark:text-gray-400">
                                            Clique em um dia para ver os ciclos
                                        </p>
                                    </div>
                                </div>
                            )}

                            <div className="flex items-center gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 shadow-sm dark:border-gray-700 dark:bg-gray-800/80">
                                <button
                                    type="button"
                                    onClick={() => shiftMonth(-1)}
                                    className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-indigo-600 dark:hover:bg-gray-700 dark:hover:text-indigo-300"
                                    aria-label="Mês anterior"
                                >
                                    <Icon name="chevron-left" className="text-xs" />
                                </button>
                                <span className="min-w-[8.5rem] px-2 text-center text-sm font-semibold text-gray-800 dark:text-gray-100">
                                    {formatMonthLabel(calendar.month)}
                                    {processingMonth ? (
                                        <Icon name="spinner" className="ml-1.5 animate-spin text-indigo-500" />
                                    ) : null}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => shiftMonth(1)}
                                    className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-indigo-600 dark:hover:bg-gray-700 dark:hover:text-indigo-300"
                                    aria-label="Próximo mês"
                                >
                                    <Icon name="chevron-right" className="text-xs" />
                                </button>
                            </div>
                        </div>

                        {!compact && (
                            <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                <StatCard icon="bolt" label="A gerar" value={monthStats.generate} tone="amber" />
                                <StatCard icon="clock" label="Vencimentos" value={monthStats.due} tone="indigo" />
                                <StatCard icon="circle-check" label="Faturados" value={monthStats.invoiced} tone="emerald" />
                                <StatCard icon="ban" label="Cancelados" value={monthStats.cancelled} tone="gray" />
                                <StatCard icon="coins" label="Volume" value={formatMoney(monthStats.totalAmount)} tone="slate" />
                            </div>
                        )}

                        <div className={`flex flex-wrap gap-2 ${compact ? 'mt-2' : 'mt-2.5'}`}>
                            {legendItems.map((item) => (
                                <span
                                    key={item.key}
                                    className={`inline-flex items-center gap-1 rounded-full border border-gray-200/80 bg-white/70 px-2.5 py-0.5 text-gray-600 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-300 ${compact ? 'text-[11px]' : 'text-[11px] shadow-sm'}`}
                                >
                                    <span className={`rounded-full ring-2 ${compact ? 'h-2 w-2' : 'h-2 w-2'} ${item.dot} ${item.ring}`} />
                                    {item.label}
                                </span>
                            ))}
                        </div>
                    </div>

                    <div
                        className={[
                            'flex min-h-0 flex-1 flex-col transition-opacity',
                            compact ? 'px-4 py-3' : 'px-4 py-3',
                            processingMonth ? 'opacity-60' : '',
                        ].join(' ')}
                    >
                        <div className={`mb-2 grid shrink-0 grid-cols-7 ${compact ? 'gap-2' : 'gap-1.5'}`}>
                            {weekdayLabels.map((label, index) => (
                                <div
                                    key={label}
                                    className={[
                                        'py-1 text-center font-semibold uppercase tracking-wide',
                                        compact ? 'text-xs' : 'text-[11px]',
                                        index === 0 || index === 6
                                            ? 'text-gray-400'
                                            : 'text-gray-500 dark:text-gray-400',
                                    ].join(' ')}
                                >
                                    {label}
                                </div>
                            ))}
                        </div>

                        <div
                            className={[
                                'grid flex-1 grid-cols-7 auto-rows-fr',
                                compact ? 'min-h-[calc(100dvh-16rem)] gap-2' : 'gap-1.5',
                            ].join(' ')}
                        >
                            {blanks.map((key) => (
                                <div key={key} className={blankCellClass} />
                            ))}
                            {calendar.days.map((day) => {
                                const dayOfWeek = new Date(`${day.date}T12:00:00`).getDay();

                                return (
                                    <DayCell
                                        key={day.date}
                                        day={day}
                                        isSelected={modalDate === day.date}
                                        isToday={day.date === today}
                                        isWeekend={dayOfWeek === 0 || dayOfWeek === 6}
                                        onSelect={setModalDate}
                                        compact={compact}
                                    />
                                );
                            })}
                        </div>
                    </div>
                </div>
            </div>

            <CompactFormModal
                show={Boolean(modalDate)}
                title={modalDate ? dayLabel.charAt(0).toUpperCase() + dayLabel.slice(1) : ''}
                subtitle={modalDate ? (modalItems.length > 0 ? modalSubtitle : 'Nenhum ciclo neste dia') : null}
                icon="calendar-day"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setModalDate(null)}
                tourOverlay="show"
            >
                {modalDate ? (
                    <div className="space-y-3 p-4">
                        {modalItems.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-gray-200 px-4 py-10 text-center dark:border-gray-700">
                                <span className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-gray-400 dark:bg-gray-800">
                                    <Icon name="calendar-xmark" className="text-lg" />
                                </span>
                                <p className="text-sm font-medium text-gray-700 dark:text-gray-200">
                                    Dia sem faturamento
                                </p>
                                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    Não há ciclos para gerar ou vencer nesta data.
                                </p>
                            </div>
                        ) : (
                            modalItems.map((item) => (
                                <EventCard
                                    key={item.id}
                                    item={item}
                                    canInvoice={canInvoice}
                                    onGenerate={onGenerate}
                                    onShowCycle={handleShowCycle}
                                    onOpenRental={onOpenRental}
                                />
                            ))
                        )}
                    </div>
                ) : null}
            </CompactFormModal>
        </>
    );
}
