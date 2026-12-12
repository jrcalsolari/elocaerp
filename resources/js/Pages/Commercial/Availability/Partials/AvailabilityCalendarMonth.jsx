import AvailabilityDayCell, { cellTitle } from '@/Pages/Commercial/Availability/Partials/AvailabilityDayCell';
import { toCalendarDateInput } from '@/utils/datetime';
import AvailabilityMonthNav from '@/Pages/Commercial/Availability/Partials/AvailabilityMonthNav';
import CompactFormModal from '@/Components/CompactFormModal';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import { controlModeLabels } from '@/config/constants';
import { useMemo, useState } from 'react';

const weekdayLabels = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

const legendItems = [
    { key: 'available', label: 'Disponível', dot: 'bg-emerald-400', ring: 'ring-emerald-400/30' },
    { key: 'projected', label: 'Projetado', dot: 'bg-amber-400', ring: 'ring-amber-400/30' },
    { key: 'unavailable', label: 'Indisponível', dot: 'bg-red-400', ring: 'ring-red-400/30' },
    { key: 'at_risk', label: 'Em risco', dot: 'bg-rose-400', ring: 'ring-rose-400/30' },
];

function inPeriod(date, start, end) {
    return Boolean(date && start && end && date >= start && date <= end);
}

function isUnavailable(cell) {
    return Boolean(cell?.tracks_stock && (cell.tone === 'unavailable' || Number(cell.available) <= 0));
}

function daysOfMonth(month) {
    if (!month) {
        return [];
    }

    const [year, monthNumber] = month.split('-').map(Number);
    const last = new Date(year, monthNumber, 0).getDate();

    return Array.from({ length: last }, (_, index) => (
        `${month}-${String(index + 1).padStart(2, '0')}`
    ));
}

function formatDayLabel(value) {
    if (!value) {
        return '';
    }

    return new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatCountPhrase(count, singular, plural) {
    return `${count} ${count === 1 ? singular : plural}`;
}

export function formatDayAccessibleName(date, counts = {}, { isToday = false } = {}) {
    const dateLabel = new Date(`${date}T12:00:00`).toLocaleDateString('pt-BR', {
        day: 'numeric',
        month: 'long',
    });

    const parts = [isToday ? `${dateLabel}, hoje` : dateLabel];

    if (counts.available > 0) {
        parts.push(formatCountPhrase(counts.available, 'livre', 'livres'));
    }

    if (counts.projected > 0) {
        parts.push(formatCountPhrase(counts.projected, 'projetado', 'projetados'));
    }

    if (counts.unavailable > 0) {
        parts.push(formatCountPhrase(counts.unavailable, 'indisponível', 'indisponíveis'));
    }

    if (counts.at_risk > 0) {
        parts.push(formatCountPhrase(counts.at_risk, 'em risco', 'em risco'));
    }

    if (parts.length === 1) {
        parts.push('sem indicadores de disponibilidade');
    }

    return parts.join(', ');
}

function StatCard({ icon, label, value, tone }) {
    const tones = {
        emerald: 'from-emerald-500/10 to-teal-500/5 border-emerald-200/80 text-emerald-700 dark:border-emerald-800/60 dark:text-emerald-300',
        amber: 'from-amber-500/10 to-orange-500/5 border-amber-200/80 text-amber-700 dark:border-amber-800/60 dark:text-amber-300',
        red: 'from-red-500/10 to-rose-500/5 border-red-200/80 text-red-700 dark:border-red-800/60 dark:text-red-300',
        rose: 'from-rose-500/10 to-pink-500/5 border-rose-200/80 text-rose-700 dark:border-rose-800/60 dark:text-rose-300',
        indigo: 'from-indigo-500/10 to-violet-500/5 border-indigo-200/80 text-indigo-700 dark:border-indigo-800/60 dark:text-indigo-300',
    };

    return (
        <div className={`rounded-xl border bg-gradient-to-br px-3 py-2 ${tones[tone] ?? tones.indigo}`}>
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

function summarizeDay(rows, date, highlighted) {
    const counts = {
        available: 0,
        projected: 0,
        unavailable: 0,
        at_risk: 0,
        untracked: 0,
    };

    rows.forEach((row) => {
        const cell = row.days?.find((day) => day.date === date);

        if (!cell?.tracks_stock) {
            counts.untracked += 1;
            return;
        }

        if (isUnavailable(cell)) {
            counts.unavailable += 1;
            return;
        }

        if (cell.tone === 'at_risk') {
            counts.at_risk += 1;
            return;
        }

        if (cell.tone === 'projected') {
            counts.projected += 1;
            return;
        }

        counts.available += 1;
    });

    let surface = 'border-gray-100/80 bg-white/60 hover:border-indigo-200 hover:bg-indigo-50/40 dark:border-gray-800/80 dark:bg-gray-900/40 dark:hover:border-indigo-800 dark:hover:bg-indigo-950/20';

    if (highlighted && counts.unavailable > 0) {
        surface = 'border-red-200/80 bg-gradient-to-br from-red-50/90 to-rose-50/30 dark:border-red-900/50 dark:from-red-950/40 dark:to-rose-950/20';
    } else if (highlighted && counts.at_risk > 0) {
        surface = 'border-rose-200/80 bg-gradient-to-br from-rose-50/90 to-pink-50/30 dark:border-rose-900/50 dark:from-rose-950/40 dark:to-pink-950/20';
    } else if (highlighted) {
        surface = 'border-indigo-200/80 bg-gradient-to-br from-indigo-50/80 to-violet-50/30 dark:border-indigo-900/50 dark:from-indigo-950/40 dark:to-violet-950/20';
    } else if (counts.unavailable > 0) {
        surface = 'border-red-100/70 bg-gradient-to-br from-red-50/50 to-white dark:border-red-900/40 dark:from-red-950/20 dark:to-gray-900/40';
    } else if (counts.projected > 0) {
        surface = 'border-amber-200/70 bg-gradient-to-br from-amber-50/70 to-orange-50/20 dark:border-amber-900/40 dark:from-amber-950/30 dark:to-orange-950/10';
    }

    return { counts, surface };
}

function DayCell({ date, rows, highlighted, isToday, isWeekend, isSelected, onSelect }) {
    const { counts, surface } = summarizeDay(rows, date, highlighted);
    const busy = counts.available + counts.projected + counts.unavailable + counts.at_risk > 0;

    let daySurface = surface;

    if (!highlighted && isWeekend && !busy) {
        daySurface = 'border-gray-100/60 bg-gray-50/50 dark:border-gray-800/60 dark:bg-gray-950/30';
    }

    return (
        <button
            type="button"
            onClick={() => onSelect(date)}
            aria-label={formatDayAccessibleName(date, counts, { isToday })}
            aria-pressed={isSelected}
            aria-current={isToday ? 'date' : undefined}
            className={[
                'group relative flex min-h-[4.5rem] h-full flex-col rounded-xl border p-2 text-left transition duration-200',
                'focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/60',
                daySurface,
                isSelected ? 'ring-2 ring-indigo-500/70 ring-offset-1 ring-offset-white dark:ring-offset-gray-900' : '',
                isToday && !isSelected ? 'shadow-sm shadow-indigo-500/10' : '',
            ].join(' ')}
        >
            <span
                aria-hidden="true"
                className={[
                    'inline-flex h-8 w-8 items-center justify-center rounded-full text-sm font-semibold tabular-nums',
                    isToday
                        ? 'bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-sm'
                        : 'text-gray-700 group-hover:text-indigo-700 dark:text-gray-200 dark:group-hover:text-indigo-300',
                ].join(' ')}
            >
                {Number(date.slice(-2))}
            </span>

            <div aria-hidden="true" className="mt-auto flex flex-wrap gap-1 pt-1">
                {counts.available > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-medium text-emerald-800 dark:text-emerald-200">
                        <span className="h-1.5 w-1.5 rounded-full bg-emerald-500" />
                        {counts.available}
                    </span>
                )}
                {counts.projected > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-medium text-amber-800 dark:text-amber-200">
                        <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                        {counts.projected}
                    </span>
                )}
                {counts.unavailable > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-red-500/15 px-1.5 py-0.5 text-[10px] font-medium text-red-800 dark:text-red-200">
                        <span className="h-1.5 w-1.5 rounded-full bg-red-500" />
                        {counts.unavailable}
                    </span>
                )}
                {counts.at_risk > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-rose-500/15 px-1.5 py-0.5 text-[10px] font-medium text-rose-800 dark:text-rose-200">
                        <span className="h-1.5 w-1.5 rounded-full bg-rose-500" />
                        {counts.at_risk}
                    </span>
                )}
            </div>
        </button>
    );
}

function ProductDayCard({ row, cell, blocked, onRent, canRent }) {
    return (
        <article className="rounded-xl border border-gray-200/80 bg-white/80 p-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/60">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0">
                    <p className="font-semibold text-gray-900 dark:text-gray-100">{row.name}</p>
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {row.sku ? `${row.sku} · ` : ''}
                        {controlModeLabels[row.control_mode] ?? row.control_mode}
                    </p>
                </div>
                {blocked && (
                    <span className="rounded-full bg-red-500/15 px-2 py-0.5 text-[11px] font-medium text-red-800 dark:text-red-200">
                        Sem disponibilidade
                    </span>
                )}
            </div>
            <div className="mt-3 rounded-lg bg-gray-50 px-3 py-2 dark:bg-gray-800/60" title={cellTitle(cell)}>
                <AvailabilityDayCell cell={cell} />
            </div>
            {canRent ? (
                <div className="mt-3 flex justify-end">
                    <PrimaryButton type="button" className="!py-1.5 !text-xs" onClick={() => onRent?.(row.id)}>
                        {blocked ? 'Locar mesmo assim' : 'Locar neste período'}
                    </PrimaryButton>
                </div>
            ) : null}
        </article>
    );
}

export default function AvailabilityCalendarMonth({
    month,
    rows = [],
    summary = {},
    periodStart,
    periodEnd,
    onMonthChange,
    processing = false,
    onRentProduct = null,
    canRent = false,
}) {
    const [selectedDate, setSelectedDate] = useState(null);
    const dates = daysOfMonth(month);
    const firstWeekday = dates[0] ? new Date(`${dates[0]}T12:00:00`).getDay() : 0;
    const blanks = Array.from({ length: firstWeekday }, (_, index) => `blank-${index}`);
    const today = useMemo(() => toCalendarDateInput(), []);
    const dayLabel = formatDayLabel(selectedDate);
    const visibleLegend = periodStart && periodEnd
        ? [{ key: 'rental', label: 'Período da locação', dot: 'bg-indigo-400', ring: 'ring-indigo-400/30' }, ...legendItems]
        : legendItems;

    const displaySummary = useMemo(() => {
        if (selectedDate) {
            const { counts } = summarizeDay(rows, selectedDate, false);

            return {
                available: counts.available,
                partial: counts.projected,
                unavailable: counts.unavailable,
                at_risk: counts.at_risk,
                scope: 'day',
            };
        }

        return {
            available: summary.available ?? 0,
            partial: summary.partial ?? 0,
            unavailable: summary.unavailable ?? 0,
            at_risk: summary.at_risk ?? 0,
            scope: 'period',
        };
    }, [rows, selectedDate, summary]);

    const selectedRows = selectedDate
        ? rows.map((row) => ({
            row,
            cell: row.days?.find((day) => day.date === selectedDate),
            blocked: inPeriod(selectedDate, periodStart, periodEnd)
                && isUnavailable(row.days?.find((day) => day.date === selectedDate)),
        }))
        : [];

    return (
        <>
            <div className="flex min-h-0 flex-1 flex-col overflow-hidden rounded-2xl border border-gray-200/80 bg-gradient-to-b from-white via-white to-indigo-50/30 shadow-sm dark:border-gray-700/80 dark:from-gray-900 dark:via-gray-900 dark:to-indigo-950/20">
                <div className="h-0.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400" />

                <div className="border-b border-gray-200/70 px-4 py-2.5 dark:border-gray-700/70">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex min-w-0 items-center gap-2">
                            <span className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-indigo-500 to-violet-600 text-white shadow-sm">
                                <Icon name="calendar-days" className="text-xs" />
                            </span>
                            <h2 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                                Calendário
                            </h2>
                        </div>
                        <AvailabilityMonthNav
                            month={month}
                            onMonthChange={onMonthChange}
                            processing={processing}
                        />
                    </div>

                    <p className="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                        {displaySummary.scope === 'day'
                            ? 'Resumo do dia selecionado'
                            : 'Resumo do mês, com todos os produtos'}
                    </p>

                    <div className="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        <StatCard icon="circle-check" label="Livres" value={displaySummary.available} tone="emerald" />
                        <StatCard icon="clock" label="Com compromisso" value={displaySummary.partial} tone="amber" />
                        <StatCard icon="ban" label="Indisponíveis" value={displaySummary.unavailable} tone="red" />
                        <StatCard icon="triangle-exclamation" label="Em risco" value={displaySummary.at_risk} tone="rose" />
                    </div>

                    <div className="mt-2 flex flex-wrap gap-2">
                        {visibleLegend.map((item) => (
                            <span
                                key={item.key}
                                className="inline-flex items-center gap-1 rounded-full border border-gray-200/80 bg-white/70 px-2.5 py-0.5 text-[11px] text-gray-600 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-300"
                            >
                                <span className={`h-2 w-2 rounded-full ring-2 ${item.dot} ${item.ring}`} />
                                {item.label}
                            </span>
                        ))}
                    </div>
                </div>

                <div className={`flex min-h-0 flex-1 flex-col px-4 py-3 ${processing ? 'opacity-60' : ''}`}>
                    <div className="mb-2 grid shrink-0 grid-cols-7 gap-2">
                        {weekdayLabels.map((label, index) => (
                            <div
                                key={label}
                                className={[
                                    'py-1 text-center text-xs font-semibold uppercase tracking-wide',
                                    index === 0 || index === 6
                                        ? 'text-gray-400'
                                        : 'text-gray-500 dark:text-gray-400',
                                ].join(' ')}
                            >
                                {label}
                            </div>
                        ))}
                    </div>
                    <div className="grid auto-rows-fr grid-cols-7 gap-2">
                        {blanks.map((key) => (
                            <div key={key} className="h-full min-h-[4.5rem] rounded-xl bg-transparent" />
                        ))}
                        {dates.map((date) => {
                            const dayOfWeek = new Date(`${date}T12:00:00`).getDay();

                            return (
                                <DayCell
                                    key={date}
                                    date={date}
                                    rows={rows}
                                    highlighted={inPeriod(date, periodStart, periodEnd)}
                                    isToday={date === today}
                                    isWeekend={dayOfWeek === 0 || dayOfWeek === 6}
                                    isSelected={selectedDate === date}
                                    onSelect={setSelectedDate}
                                />
                            );
                        })}
                    </div>
                </div>

            </div>

            <CompactFormModal
                show={Boolean(selectedDate)}
                title={selectedDate ? dayLabel.charAt(0).toUpperCase() + dayLabel.slice(1) : ''}
                subtitle={selectedDate
                    ? (rows.length === 1 ? '1 produto neste dia' : `${rows.length} produtos neste dia`)
                    : null}
                icon="calendar-day"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setSelectedDate(null)}
                tourOverlay="show"
            >
                {selectedDate ? (
                    <div className="space-y-3 p-4">
                        {selectedRows.length === 0 ? (
                            <div className="rounded-xl border border-dashed border-gray-200 px-4 py-10 text-center dark:border-gray-700">
                                <span className="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-gray-100 text-gray-400 dark:bg-gray-800">
                                    <Icon name="calendar-xmark" className="text-lg" />
                                </span>
                                <p className="text-sm font-medium text-gray-700 dark:text-gray-200">
                                    Nenhum produto neste dia
                                </p>
                            </div>
                        ) : (
                            selectedRows.map(({ row, cell, blocked }) => (
                                <ProductDayCard
                                    key={row.id}
                                    row={row}
                                    cell={cell}
                                    blocked={blocked}
                                    canRent={canRent}
                                    onRent={onRentProduct}
                                />
                            ))
                        )}
                    </div>
                ) : null}
            </CompactFormModal>
        </>
    );
}
