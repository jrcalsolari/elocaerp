import CompactFormModal from '@/Components/CompactFormModal';
import Icon from '@/Components/Icon';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import FieldDispatchMap from '@/Components/Field/FieldDispatchMap';
import FieldDispatchVisitCard from '@/Pages/Field/Dispatch/Partials/FieldDispatchVisitCard';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { pluralizePt } from '@/utils/pluralizePt';
import { useMemo, useState } from 'react';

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

function SidebarVisitRow({ visit, active, statusEntity, onSelect, onDetails }) {
    const hasCoords = visit.latitude != null && visit.longitude != null;

    return (
        <article
            className={[
                'rounded-xl border px-3 py-2.5 transition',
                active
                    ? 'border-indigo-400 bg-indigo-50/80 ring-1 ring-indigo-500/30 dark:border-indigo-600 dark:bg-indigo-950/40'
                    : 'border-gray-200/80 bg-white/80 hover:border-indigo-200 dark:border-gray-700 dark:bg-gray-900/50',
            ].join(' ')}
        >
            <button type="button" className="w-full text-left" onClick={() => onSelect(visit.id)}>
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                        <p className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                            O.S. {visit.service_order_number ?? '—'}
                            <span className="ml-1 text-xs font-normal text-gray-500">#{visit.sequence ?? '—'}</span>
                        </p>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {formatTimeLabel(visit.scheduled_at)} · {visit.technician_name ?? 'Sem responsável'}
                        </p>
                        {visit.address_label ? (
                            <p className="mt-1 truncate text-xs text-gray-500">{visit.address_label}</p>
                        ) : null}
                    </div>
                    {!hasCoords ? (
                        <span className="shrink-0 rounded-full bg-amber-500/15 px-2 py-0.5 text-[10px] font-medium text-amber-800 dark:text-amber-200">
                            Sem GPS
                        </span>
                    ) : null}
                </div>
            </button>
            <div className="mt-2 flex items-center justify-between gap-2">
                <StatusBadge value={visit.status} entityType={statusEntity} />
                <button
                    type="button"
                    className="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                    onClick={() => onDetails(visit)}
                >
                    Detalhes
                </button>
            </div>
        </article>
    );
}

function TechnicianLocationRow({ tech }) {
    const recordedLabel = tech.recorded_at ? formatDateTime(tech.recorded_at) : 'Sem horário';

    return (
        <article className="rounded-xl border border-emerald-200/80 bg-emerald-50/50 px-3 py-2.5 dark:border-emerald-900/50 dark:bg-emerald-950/30">
            <p className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">
                {tech.technician_name ?? 'Colaborador'}
            </p>
            <p className="mt-0.5 text-xs text-emerald-800 dark:text-emerald-200">GPS · {recordedLabel}</p>
            <button
                type="button"
                className="mt-2 text-xs font-medium text-emerald-700 hover:underline dark:text-emerald-300"
                onClick={() => window.open(
                    `https://www.openstreetmap.org/?mlat=${tech.latitude}&mlon=${tech.longitude}#map=16/${tech.latitude}/${tech.longitude}`,
                    '_blank',
                    'noopener,noreferrer',
                )}
            >
                Abrir no mapa
            </button>
        </article>
    );
}

export default function FieldDispatchMapPanel({
    visits = [],
    technicianLocations = [],
    filters = {},
    statusEntity,
}) {
    const [selectedVisitId, setSelectedVisitId] = useState(null);
    const [detailVisit, setDetailVisit] = useState(null);

    const { mapped, unmapped, periodLabel } = useMemo(() => {
        const withCoords = [];
        const withoutCoords = [];

        visits.forEach((visit) => {
            if (visit.latitude != null && visit.longitude != null) {
                withCoords.push(visit);
            } else {
                withoutCoords.push(visit);
            }
        });

        let label = 'Período selecionado';
        if (filters.date_from && filters.date_to) {
            label = filters.date_from === filters.date_to
                ? formatDate(filters.date_from)
                : `${formatDate(filters.date_from)} — ${formatDate(filters.date_to)}`;
        }

        return {
            mapped: withCoords,
            unmapped: withoutCoords,
            periodLabel: label,
        };
    }, [visits, filters.date_from, filters.date_to]);

    const sortedVisits = useMemo(
        () => [...visits].sort((a, b) => String(a.scheduled_at).localeCompare(String(b.scheduled_at))),
        [visits],
    );

    return (
        <>
            <div className="rounded-2xl border border-gray-200/80 bg-white p-4 shadow-sm dark:border-gray-700/80 dark:bg-gray-900">
                <div className="mb-4 flex flex-wrap items-start justify-between gap-3">
                    <div className="flex items-center gap-2">
                        <span className="flex h-8 w-8 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white">
                            <Icon name="map" className="text-sm" />
                        </span>
                        <div>
                            <h2 className="text-base font-semibold text-gray-900 dark:text-gray-100">Mapa de campo</h2>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                {periodLabel} · {pluralizePt(technicianLocations.length, 'colaborador', 'colaboradores')} com GPS
                            </p>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2 text-xs">
                        <span className="rounded-full bg-indigo-500/10 px-2.5 py-1 font-medium text-indigo-800 dark:text-indigo-200">
                            {mapped.length} no mapa
                        </span>
                        {unmapped.length > 0 ? (
                            <span className="rounded-full bg-amber-500/10 px-2.5 py-1 font-medium text-amber-800 dark:text-amber-200">
                                {unmapped.length} sem coordenadas
                            </span>
                        ) : null}
                    </div>
                </div>

                <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <FieldDispatchMap
                        visits={visits}
                        technicianLocations={technicianLocations}
                        selectedVisitId={selectedVisitId}
                        onSelectVisit={setSelectedVisitId}
                        className="h-[min(520px,58vh)] min-h-[360px] shadow-inner ring-1 ring-gray-200/80 dark:ring-gray-700/80"
                    />

                    <aside className="flex max-h-[min(520px,58vh)] min-h-[360px] flex-col gap-3 overflow-hidden">
                        <div className="flex min-h-0 flex-1 flex-col rounded-xl border border-emerald-200/80 bg-emerald-50/30 dark:border-emerald-900/40 dark:bg-emerald-950/20">
                            <div className="border-b border-emerald-200/80 px-3 py-2.5 dark:border-emerald-900/40">
                                <p className="text-xs font-semibold uppercase tracking-wide text-emerald-800 dark:text-emerald-200">
                                    Colaboradores (GPS)
                                </p>
                                <p className="text-sm text-gray-700 dark:text-gray-300">
                                    {pluralizePt(technicianLocations.length, 'posição', 'posições')} recentes
                                </p>
                            </div>
                            <div className="flex-1 space-y-2 overflow-y-auto p-3">
                                {technicianLocations.length === 0 ? (
                                    <p className="py-4 text-center text-xs text-gray-500">
                                        Nenhum ponto nas últimas 24h. Abra o app Campo com permissão de localização.
                                    </p>
                                ) : (
                                    technicianLocations.map((tech) => (
                                        <TechnicianLocationRow key={tech.field_technician_id} tech={tech} />
                                    ))
                                )}
                            </div>
                        </div>

                        <div className="flex min-h-0 flex-[1.2] flex-col rounded-xl border border-gray-200/80 bg-gray-50/50 dark:border-gray-700/80 dark:bg-gray-950/40">
                        <div className="border-b border-gray-200/80 px-3 py-2.5 dark:border-gray-700/80">
                            <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Visitas agendadas</p>
                            <p className="text-sm text-gray-700 dark:text-gray-300">{visits.length} no período</p>
                        </div>
                        <div className="flex-1 space-y-2 overflow-y-auto p-3">
                            {sortedVisits.length === 0 ? (
                                <p className="py-8 text-center text-sm text-gray-500">Nenhuma visita no período.</p>
                            ) : (
                                sortedVisits.map((visit) => (
                                    <SidebarVisitRow
                                        key={visit.id}
                                        visit={visit}
                                        active={visit.id === selectedVisitId}
                                        statusEntity={statusEntity}
                                        onSelect={setSelectedVisitId}
                                        onDetails={setDetailVisit}
                                    />
                                ))
                            )}
                        </div>
                        </div>
                    </aside>
                </div>
            </div>

            <CompactFormModal
                show={Boolean(detailVisit)}
                title={detailVisit ? `O.S. ${detailVisit.service_order_number ?? '—'}` : ''}
                subtitle={detailVisit ? formatDateTime(detailVisit.scheduled_at) : ''}
                icon="map-location-dot"
                maxWidth="2xl"
                zIndex={200}
                onClose={() => setDetailVisit(null)}
            >
                {detailVisit ? (
                    <div className="space-y-3 p-4">
                        <FieldDispatchVisitCard visit={detailVisit} statusEntity={statusEntity} />
                        <div className="flex flex-wrap justify-end gap-2">
                            {detailVisit.latitude != null && detailVisit.longitude != null ? (
                                <SecondaryButton
                                    type="button"
                                    icon="arrow-up-right-from-square"
                                    onClick={() => window.open(
                                        `https://www.openstreetmap.org/?mlat=${detailVisit.latitude}&mlon=${detailVisit.longitude}#map=16/${detailVisit.latitude}/${detailVisit.longitude}`,
                                        '_blank',
                                        'noopener,noreferrer',
                                    )}
                                >
                                    Abrir no OpenStreetMap
                                </SecondaryButton>
                            ) : null}
                            <SecondaryButton type="button" onClick={() => setDetailVisit(null)}>Fechar</SecondaryButton>
                        </div>
                    </div>
                ) : null}
            </CompactFormModal>
        </>
    );
}
