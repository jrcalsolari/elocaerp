import CompactFormModal from '@/Components/CompactFormModal';
import { toCalendarDateInput } from '@/utils/datetime';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import { financialTitleStatusLabels, financialTitleStatusTones } from '@/config/constants';
import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';
import { useMemo, useState } from 'react';

const weekdayLabels = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

const formatMonthLabel = (month) => {
    const [year, monthNumber] = month.split('-').map(Number);
    const label = new Date(year, monthNumber - 1, 1).toLocaleDateString('pt-BR', {
        month: 'long',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
};

function daySummary(day) {
    const parts = [];
    const overdue = day.overdue_count ?? 0;
    const open = day.open_count ?? 0;
    const settled = day.settled_count ?? 0;

    if (overdue > 0) {
        parts.push(overdue === 1 ? '1 vencido' : `${overdue} vencidos`);
    }

    if (open > 0) {
        parts.push(pluralizePt(open, 'em aberto', 'em aberto'));
    }

    if (settled > 0) {
        parts.push(settled === 1 ? '1 recebido' : `${settled} recebidos`);
    }

    return parts.length > 0 ? parts.join(' · ') : 'Sem vencimentos';
}

function DayCell({ day, isSelected, isToday, isWeekend, onSelect }) {
    const busy = (day.open_count ?? 0) > 0 || (day.overdue_count ?? 0) > 0 || (day.settled_count ?? 0) > 0;

    let surface = 'border-gray-100/80 bg-white/60 hover:border-indigo-200 hover:bg-indigo-50/40 dark:border-gray-800/80 dark:bg-gray-900/40';

    if ((day.overdue_count ?? 0) > 0) {
        surface = 'border-rose-200/80 bg-gradient-to-br from-rose-50/90 to-orange-50/30 dark:border-rose-900/50 dark:from-rose-950/40';
    } else if ((day.open_count ?? 0) > 0) {
        surface = 'border-indigo-200/80 bg-gradient-to-br from-indigo-50/80 to-violet-50/30 dark:border-indigo-900/50 dark:from-indigo-950/40';
    } else if ((day.settled_count ?? 0) > 0) {
        surface = 'border-emerald-200/80 bg-gradient-to-br from-emerald-50/90 to-teal-50/40 dark:border-emerald-900/50 dark:from-emerald-950/40';
    } else if (isWeekend) {
        surface = 'border-gray-100/60 bg-gray-50/50 dark:border-gray-800/60 dark:bg-gray-950/30';
    }

    return (
        <button
            type="button"
            onClick={() => onSelect(day.date)}
            className={[
                'group relative flex min-h-[4.25rem] flex-col rounded-xl border p-1.5 text-left transition',
                surface,
                isSelected ? 'ring-2 ring-indigo-500/70 ring-offset-1 ring-offset-white dark:ring-offset-gray-900' : '',
            ].join(' ')}
            title={daySummary(day)}
        >
            <span
                className={[
                    'inline-flex h-6 w-6 items-center justify-center rounded-full text-xs font-semibold tabular-nums',
                    isToday
                        ? 'bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-sm'
                        : 'text-gray-700 dark:text-gray-200',
                ].join(' ')}
            >
                {Number(day.date.slice(-2))}
            </span>
            <div className="mt-auto flex flex-wrap gap-1 pt-1">
                {(day.overdue_count ?? 0) > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-rose-500/15 px-1.5 py-0.5 text-[9px] font-medium text-rose-800 dark:text-rose-200">
                        {day.overdue_count}
                    </span>
                )}
                {(day.open_count ?? 0) > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-indigo-500/15 px-1.5 py-0.5 text-[9px] font-medium text-indigo-800 dark:text-indigo-200">
                        {day.open_count}
                    </span>
                )}
                {(day.settled_count ?? 0) > 0 && (
                    <span className="inline-flex items-center gap-0.5 rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[9px] font-medium text-emerald-800 dark:text-emerald-200">
                        {day.settled_count}
                    </span>
                )}
            </div>
        </button>
    );
}

function TitleCard({ item, onShow, onSettle }) {
    const canSettle = ['open', 'partial'].includes(item.status) && Number(item.remaining ?? 0) > 0;

    return (
        <article className="rounded-xl border border-gray-200/80 bg-white/80 p-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/60">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <button
                    type="button"
                    className="text-left font-semibold text-gray-900 hover:text-indigo-600 dark:text-gray-100"
                    onClick={() => onShow?.(item)}
                >
                    {item.description || 'Título'}
                </button>
                <StatusBadge
                    entityType="financial_title"
                    value={item.status}
                    labels={financialTitleStatusLabels}
                    tones={financialTitleStatusTones}
                />
            </div>
            {item.partner_name ? (
                <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{item.partner_name}</p>
            ) : null}
            <p className="mt-2 text-sm font-semibold tabular-nums text-indigo-900 dark:text-indigo-100">
                {formatMoney(item.remaining ?? item.amount)}
            </p>
            {canSettle ? (
                <div className="mt-3 flex justify-end">
                    <PrimaryButton type="button" className="!py-1.5 !text-xs" onClick={() => onSettle?.(item)}>
                        Confirmar recebimento
                    </PrimaryButton>
                </div>
            ) : null}
        </article>
    );
}

export default function FinancialTitleDueCalendar({
    calendar,
    onMonthChange,
    onShowTitle,
    onSettleTitle,
    processingMonth = false,
}) {
    const today = useMemo(() => toCalendarDateInput(), []);
    const [modalDate, setModalDate] = useState(null);

    if (!calendar?.days?.length) {
        return null;
    }

    const itemsByDate = useMemo(() => {
        const map = new Map();
        (calendar.items ?? []).forEach((item) => {
            if (!item.due_date) {
                return;
            }
            if (!map.has(item.due_date)) {
                map.set(item.due_date, []);
            }
            map.get(item.due_date).push(item);
        });

        return map;
    }, [calendar.items]);

    const modalItems = modalDate ? (itemsByDate.get(modalDate) ?? []) : [];
    const firstWeekday = new Date(`${calendar.month}-01T12:00:00`).getDay();
    const blanks = Array.from({ length: firstWeekday }, (_, i) => `blank-${i}`);

    const shiftMonth = (delta) => {
        const [year, month] = calendar.month.split('-').map(Number);
        const date = new Date(year, month - 1 + delta, 1);
        const next = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
        setModalDate(null);
        onMonthChange?.(next);
    };

    return (
        <>
            <div className="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-700/80 dark:bg-gray-900">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white">
                            <Icon name="calendar-days" className="text-sm" />
                        </span>
                        <div>
                            <h2 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                Calendário de vencimentos
                            </h2>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                Por data de vencimento — distinto do faturamento recorrente
                            </p>
                        </div>
                    </div>
                    <div className="flex items-center gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 dark:border-gray-700 dark:bg-gray-800/80">
                        <button type="button" onClick={() => shiftMonth(-1)} className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100" aria-label="Mês anterior">
                            <Icon name="chevron-left" className="text-xs" />
                        </button>
                        <span className="min-w-[8.5rem] px-2 text-center text-sm font-semibold text-gray-800 dark:text-gray-100">
                            {formatMonthLabel(calendar.month)}
                            {processingMonth ? <Icon name="spinner" className="ml-1.5 animate-spin text-indigo-500" /> : null}
                        </span>
                        <button type="button" onClick={() => shiftMonth(1)} className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100" aria-label="Próximo mês">
                            <Icon name="chevron-right" className="text-xs" />
                        </button>
                    </div>
                </div>

                <div className={`mb-2 grid grid-cols-7 gap-1.5 ${processingMonth ? 'opacity-60' : ''}`}>
                    {weekdayLabels.map((label) => (
                        <div key={label} className="py-1 text-center text-[11px] font-semibold uppercase tracking-wide text-gray-500">
                            {label}
                        </div>
                    ))}
                </div>

                <div className={`grid grid-cols-7 gap-1.5 ${processingMonth ? 'opacity-60' : ''}`}>
                    {blanks.map((key) => (
                        <div key={key} className="min-h-[4.25rem] rounded-xl bg-transparent" />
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
                            />
                        );
                    })}
                </div>
            </div>

            <CompactFormModal
                show={Boolean(modalDate)}
                title={modalDate ? new Date(`${modalDate}T12:00:00`).toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' }) : ''}
                subtitle={modalItems.length > 0 ? pluralizePt(modalItems.length, 'título') : 'Nenhum título neste dia'}
                icon="calendar-day"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setModalDate(null)}
            >
                <div className="space-y-3 p-4">
                    {modalItems.length === 0 ? (
                        <p className="text-center text-sm text-gray-500">Sem vencimentos nesta data.</p>
                    ) : (
                        modalItems.map((item) => (
                            <TitleCard
                                key={item.id}
                                item={item}
                                onShow={(row) => {
                                    setModalDate(null);
                                    onShowTitle?.(row);
                                }}
                                onSettle={(row) => {
                                    setModalDate(null);
                                    onSettleTitle?.(row);
                                }}
                            />
                        ))
                    )}
                    <div className="flex justify-end">
                        <SecondaryButton type="button" onClick={() => setModalDate(null)}>Fechar</SecondaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </>
    );
}
