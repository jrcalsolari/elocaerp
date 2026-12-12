import CompactFormModal from '@/Components/CompactFormModal';
import { toCalendarDateInput } from '@/utils/datetime';
import Icon from '@/Components/Icon';
import SecondaryButton from '@/Components/SecondaryButton';
import FieldDispatchVisitCard from '@/Pages/Field/Dispatch/Partials/FieldDispatchVisitCard';
import { pluralizePt } from '@/utils/pluralizePt';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const weekdayLabels = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

function scheduledVisitLabel(count) {
    return count === 1 ? '1 visita agendada' : `${count} visitas agendadas`;
}

const formatMonthLabel = (month) => {
    const [year, monthNumber] = month.split('-').map(Number);
    const label = new Date(year, monthNumber - 1, 1).toLocaleDateString('pt-BR', {
        month: 'long',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
};

function DayCell({ day, isSelected, isToday, isWeekend, onSelect }) {
    const count = day.visit_count ?? 0;
    const busy = count > 0;

    let surface = 'border-gray-100/80 bg-white/60 hover:border-indigo-200 hover:bg-indigo-50/40 dark:border-gray-800/80 dark:bg-gray-900/40';

    if (busy) {
        surface = 'border-indigo-200/80 bg-gradient-to-br from-indigo-50/80 to-violet-50/30 dark:border-indigo-900/50 dark:from-indigo-950/40';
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
            title={busy ? scheduledVisitLabel(count) : 'Sem visitas'}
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
            {busy ? (
                <div className="mt-auto flex flex-wrap gap-1 pt-1">
                    <span className="inline-flex items-center rounded-full bg-indigo-500/15 px-1.5 py-0.5 text-[9px] font-medium text-indigo-800 dark:text-indigo-200">
                        {pluralizePt(count, 'visita')}
                    </span>
                </div>
            ) : null}
        </button>
    );
}

export default function FieldDispatchCalendar({ calendar, filters = {}, statusEntity, processingMonth = false }) {
    const today = useMemo(() => toCalendarDateInput(), []);
    const [modalDate, setModalDate] = useState(null);

    if (!calendar?.days?.length) {
        return (
            <p className="rounded-xl border border-dashed border-gray-300 p-8 text-center text-sm text-gray-500 dark:border-gray-600">
                Nenhum dia no calendário para o mês selecionado.
            </p>
        );
    }

    const itemsByDate = useMemo(() => {
        const map = new Map();
        (calendar.items ?? []).forEach((item) => {
            const date = item.scheduled_date ?? (item.scheduled_at ? String(item.scheduled_at).slice(0, 10) : null);
            if (!date) {
                return;
            }
            if (!map.has(date)) {
                map.set(date, []);
            }
            map.get(date).push(item);
        });
        map.forEach((list) => list.sort((a, b) => String(a.scheduled_at).localeCompare(String(b.scheduled_at))));

        return map;
    }, [calendar.items]);

    const modalItems = modalDate ? (itemsByDate.get(modalDate) ?? []) : [];
    const firstWeekday = new Date(`${calendar.month}-01T12:00:00`).getDay();
    const blanks = Array.from({ length: firstWeekday }, (_, i) => `blank-${i}`);

    const applyMonth = (month) => {
        setModalDate(null);
        router.get(route('field.dispatch.calendar'), {
            ...filters,
            calendar_month: month,
        }, {
            preserveState: true,
            preserveScroll: true,
            only: ['visits', 'calendar', 'filters'],
        });
    };

    const shiftMonth = (delta) => {
        const [year, month] = calendar.month.split('-').map(Number);
        const date = new Date(year, month - 1 + delta, 1);
        const next = `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
        applyMonth(next);
    };

    const goToday = () => {
        const now = new Date();
        applyMonth(`${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}`);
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
                                Calendário de visitas
                            </h2>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                Clique no dia para ver visitas e reagendar horários
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <SecondaryButton type="button" onClick={goToday}>
                            Hoje
                        </SecondaryButton>
                        <div className="flex items-center gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 dark:border-gray-700 dark:bg-gray-800/80">
                            <button type="button" onClick={() => shiftMonth(-1)} className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Mês anterior">
                                <Icon name="chevron-left" className="text-xs" />
                            </button>
                            <span className="min-w-[8.5rem] px-2 text-center text-sm font-semibold text-gray-800 dark:text-gray-100">
                                {formatMonthLabel(calendar.month)}
                                {processingMonth ? <Icon name="spinner" className="ml-1.5 animate-spin text-indigo-500" /> : null}
                            </span>
                            <button type="button" onClick={() => shiftMonth(1)} className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-700" aria-label="Próximo mês">
                                <Icon name="chevron-right" className="text-xs" />
                            </button>
                        </div>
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
                subtitle={modalItems.length > 0 ? scheduledVisitLabel(modalItems.length) : 'Nenhuma visita neste dia'}
                icon="calendar-day"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setModalDate(null)}
            >
                <div className="max-h-[min(70vh,32rem)] space-y-3 overflow-y-auto p-4">
                    {modalItems.length === 0 ? (
                        <p className="text-center text-sm text-gray-500">Sem visitas agendadas nesta data.</p>
                    ) : (
                        modalItems.map((visit) => (
                            <FieldDispatchVisitCard key={visit.id} visit={visit} statusEntity={statusEntity} />
                        ))
                    )}
                    <div className="flex justify-end pt-2">
                        <SecondaryButton type="button" onClick={() => setModalDate(null)}>Fechar</SecondaryButton>
                    </div>
                </div>
            </CompactFormModal>
        </>
    );
}
