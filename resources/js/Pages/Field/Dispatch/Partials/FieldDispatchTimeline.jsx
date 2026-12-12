import CompactFormModal from '@/Components/CompactFormModal';
import Icon from '@/Components/Icon';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import FieldDispatchVisitCard from '@/Pages/Field/Dispatch/Partials/FieldDispatchVisitCard';
import { formatDate } from '@/utils/datetime';
import { pluralizePt } from '@/utils/pluralizePt';
import { useMemo, useState } from 'react';

const UNASSIGNED_LANE = '__unassigned__';

function formatTimeLabel(iso) {
    if (!iso) {
        return '—';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });
}

function formatDayHeading(dateStr) {
    const date = new Date(`${dateStr}T12:00:00`);
    const label = date.toLocaleDateString('pt-BR', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
}

function visitDateKey(visit) {
    return visit.scheduled_date ?? (visit.scheduled_at ? String(visit.scheduled_at).slice(0, 10) : null);
}

function TimelineVisitChip({ visit, statusEntity, onSelect }) {
    return (
        <button
            type="button"
            onClick={() => onSelect(visit)}
            className="min-w-[10.5rem] max-w-full rounded-xl border border-indigo-200/80 bg-gradient-to-br from-indigo-50/90 to-violet-50/40 px-3 py-2 text-left shadow-sm transition hover:border-indigo-300 hover:ring-2 hover:ring-indigo-500/30 dark:border-indigo-900/50 dark:from-indigo-950/50 dark:to-violet-950/20"
        >
            <div className="flex items-center justify-between gap-2">
                <span className="text-xs font-semibold tabular-nums text-indigo-800 dark:text-indigo-200">
                    {formatTimeLabel(visit.scheduled_at)}
                </span>
                <span className="text-[10px] font-medium uppercase tracking-wide text-gray-500">
                    #{visit.sequence ?? '—'}
                </span>
            </div>
            <p className="mt-0.5 truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                O.S. {visit.service_order_number ?? '—'}
            </p>
            <div className="mt-1.5">
                <StatusBadge value={visit.status} entityType={statusEntity} />
            </div>
        </button>
    );
}

function TechnicianLane({ label, visits, statusEntity, onSelectVisit }) {
    if (visits.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-3 border-t border-gray-100 py-4 first:border-t-0 first:pt-0 dark:border-gray-800 sm:flex-row sm:items-start">
            <div className="flex w-full shrink-0 items-start gap-2 sm:w-52">
                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-slate-600 to-slate-800 text-xs font-bold uppercase text-white">
                    {(label ?? '?').slice(0, 2)}
                </span>
                <div className="min-w-0">
                    <p className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{label}</p>
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                        {pluralizePt(visits.length, 'visita')}
                    </p>
                </div>
            </div>
            <div className="flex min-w-0 flex-1 flex-wrap gap-2">
                {visits.map((visit) => (
                    <TimelineVisitChip
                        key={visit.id}
                        visit={visit}
                        statusEntity={statusEntity}
                        onSelect={onSelectVisit}
                    />
                ))}
            </div>
        </div>
    );
}

export default function FieldDispatchTimeline({ visits = [], technicians = [], filters = {}, statusEntity }) {
    const [selectedVisit, setSelectedVisit] = useState(null);

    const technicianNames = useMemo(() => {
        const map = new Map();
        technicians.forEach((tech) => map.set(tech.id, tech.name));
        return map;
    }, [technicians]);

    const { daySections, totalVisits, activeTechnicians } = useMemo(() => {
        const byDate = new Map();

        visits.forEach((visit) => {
            const date = visitDateKey(visit);
            if (!date) {
                return;
            }
            if (!byDate.has(date)) {
                byDate.set(date, []);
            }
            byDate.get(date).push(visit);
        });

        const sortedDates = [...byDate.keys()].sort();
        const techIds = new Set();

        const sections = sortedDates.map((date) => {
            const dayVisits = byDate.get(date).sort((a, b) => String(a.scheduled_at).localeCompare(String(b.scheduled_at)));
            const byTech = new Map();

            dayVisits.forEach((visit) => {
                const laneId = visit.responsible_technician_id ?? UNASSIGNED_LANE;
                techIds.add(laneId);
                if (!byTech.has(laneId)) {
                    byTech.set(laneId, []);
                }
                byTech.get(laneId).push(visit);
            });

            const lanes = [...byTech.entries()]
                .map(([laneId, laneVisits]) => ({
                    laneId,
                    label: laneId === UNASSIGNED_LANE
                        ? 'Sem responsável'
                        : (technicianNames.get(laneId) ?? laneVisits[0]?.technician_name ?? 'Colaborador'),
                    visits: laneVisits,
                }))
                .sort((a, b) => a.label.localeCompare(b.label, 'pt-BR'));

            return { date, lanes, visitCount: dayVisits.length };
        });

        return {
            daySections: sections,
            totalVisits: visits.length,
            activeTechnicians: techIds.size,
        };
    }, [visits, technicianNames]);

    const periodLabel = useMemo(() => {
        if (filters.date_from && filters.date_to) {
            if (filters.date_from === filters.date_to) {
                return formatDayHeading(filters.date_from);
            }

            return `${formatDate(filters.date_from)} — ${formatDate(filters.date_to)}`;
        }

        return 'Período selecionado';
    }, [filters.date_from, filters.date_to]);

    return (
        <>
            <div className="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-700/80 dark:bg-gray-900">
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white">
                            <Icon name="bars-staggered" className="text-sm" />
                        </span>
                        <div>
                            <h2 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                Linha do tempo
                            </h2>
                            <p className="text-xs text-gray-500 dark:text-gray-400">{periodLabel}</p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2 text-xs">
                        <span className="rounded-full bg-indigo-500/10 px-2.5 py-1 font-medium text-indigo-800 dark:text-indigo-200">
                            {pluralizePt(totalVisits, 'visita')}
                        </span>
                        <span className="rounded-full bg-gray-500/10 px-2.5 py-1 font-medium text-gray-700 dark:text-gray-300">
                            {activeTechnicians} colaborador{activeTechnicians === 1 ? '' : 'es'}
                        </span>
                    </div>
                </div>

                {daySections.length === 0 ? (
                    <div className="rounded-xl border border-dashed border-gray-300 px-6 py-12 text-center dark:border-gray-600">
                        <Icon name="calendar-xmark" className="mx-auto mb-2 text-2xl text-gray-400" />
                        <p className="text-sm font-medium text-gray-700 dark:text-gray-300">Nenhuma visita no período</p>
                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            Ajuste as datas ou o colaborador nos filtros acima.
                        </p>
                    </div>
                ) : (
                    <div className="space-y-6">
                        {daySections.map((section) => (
                            <section
                                key={section.date}
                                className="rounded-xl border border-gray-200/80 bg-gray-50/40 p-4 dark:border-gray-700/80 dark:bg-gray-950/30"
                            >
                                <header className="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-gray-200/80 pb-3 dark:border-gray-700/80">
                                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        {formatDayHeading(section.date)}
                                    </h3>
                                    <span className="text-xs text-gray-500 dark:text-gray-400">
                                        {pluralizePt(section.visitCount, 'visita')}
                                    </span>
                                </header>
                                <div className="space-y-1">
                                    {section.lanes.map((lane) => (
                                        <TechnicianLane
                                            key={`${section.date}-${lane.laneId}`}
                                            label={lane.label}
                                            visits={lane.visits}
                                            statusEntity={statusEntity}
                                            onSelectVisit={setSelectedVisit}
                                        />
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                )}
            </div>

            <CompactFormModal
                show={Boolean(selectedVisit)}
                title={selectedVisit ? `O.S. ${selectedVisit.service_order_number ?? '—'}` : ''}
                subtitle={selectedVisit ? `Visita #${selectedVisit.sequence ?? '—'} · ${formatTimeLabel(selectedVisit.scheduled_at)}` : ''}
                icon="calendar-day"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setSelectedVisit(null)}
            >
                {selectedVisit ? (
                    <div className="space-y-3 p-4">
                        <FieldDispatchVisitCard visit={selectedVisit} statusEntity={statusEntity} />
                        <div className="flex justify-end">
                            <SecondaryButton type="button" onClick={() => setSelectedVisit(null)}>Fechar</SecondaryButton>
                        </div>
                    </div>
                ) : null}
            </CompactFormModal>
        </>
    );
}
