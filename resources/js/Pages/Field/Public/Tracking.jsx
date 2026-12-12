import FieldPublicTrackingMap from '@/Components/Field/FieldPublicTrackingMap';
import StatusBadge from '@/Components/StatusBadge';
import { formatDateTime } from '@/utils/datetime';
import { Head } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';

const POLL_IDLE_MS = 30_000;
const POLL_LIVE_MS = 10_000;

export default function Tracking({
    token,
    serviceOrder: initialOrder,
    headline: initialHeadline,
    technicianLocation: initialTech,
    technicianTrail: initialTrail = [],
    live: initialLive = false,
}) {
    const [serviceOrder, setServiceOrder] = useState(initialOrder);
    const [headline, setHeadline] = useState(initialHeadline);
    const [technicianLocation, setTechnicianLocation] = useState(initialTech);
    const [technicianTrail, setTechnicianTrail] = useState(initialTrail);
    const [live, setLive] = useState(Boolean(initialLive));
    const [lastRefreshedAt, setLastRefreshedAt] = useState(null);
    const [polling, setPolling] = useState(false);
    const [pollError, setPollError] = useState('');

    const refresh = useCallback(async () => {
        if (!token) {
            return;
        }
        setPolling(true);
        setPollError('');
        try {
            const response = await fetch(route('field.public.tracking-status', token), {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error('Falha ao atualizar');
            }
            const data = await response.json();
            setServiceOrder(data.serviceOrder ?? null);
            setHeadline(data.headline ?? '');
            setTechnicianLocation(data.technicianLocation ?? null);
            setTechnicianTrail(data.technicianTrail ?? []);
            setLive(Boolean(data.live));
            setLastRefreshedAt(data.refreshed_at ?? new Date().toISOString());
        } catch {
            setPollError('Não foi possível atualizar agora. Tentaremos de novo em instantes.');
        } finally {
            setPolling(false);
        }
    }, [token]);

    const pollMs = live ? POLL_LIVE_MS : POLL_IDLE_MS;

    useEffect(() => {
        const timer = setInterval(() => {
            void refresh();
        }, pollMs);

        return () => clearInterval(timer);
    }, [refresh, pollMs]);

    const visits = serviceOrder?.visits ?? [];
    const hasMap =
        visits.some((v) => v.latitude != null && v.longitude != null) || technicianLocation != null;

    return (
        <div className="min-h-screen bg-slate-50 dark:bg-slate-950">
            <Head title="Acompanhamento de visita" />
            <div className="mx-auto max-w-lg px-4 py-6">
                <p className="text-xs font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-400">
                    Acompanhamento
                </p>
                <h1 className="mt-1 text-2xl font-semibold text-slate-900 dark:text-white">
                    O.S. {serviceOrder?.number ?? '—'}
                </h1>
                {headline ? (
                    <p className="mt-2 text-sm text-slate-600 dark:text-slate-300">{headline}</p>
                ) : null}

                <div className="mt-3 flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        onClick={() => void refresh()}
                        disabled={polling}
                        className="rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 shadow-sm disabled:opacity-60 dark:border-slate-600 dark:bg-slate-900 dark:text-slate-200"
                    >
                        {polling ? 'Atualizando…' : 'Atualizar agora'}
                    </button>
                    {lastRefreshedAt ? (
                        <span className="text-xs text-slate-500">
                            Atualizado {formatDateTime(lastRefreshedAt)}
                        </span>
                    ) : (
                        <span className="text-xs text-slate-500">
                            {live ? 'Posição ao vivo, atualizada a cada 10 s' : 'Atualização automática a cada 30 s'}
                        </span>
                    )}
                </div>
                {pollError ? <p className="mt-2 text-xs text-amber-700 dark:text-amber-400">{pollError}</p> : null}

                {hasMap ? (
                    <div className="mt-5">
                        <FieldPublicTrackingMap
                            visits={visits}
                            technicianLocation={technicianLocation}
                            technicianTrail={technicianTrail}
                        />
                        {technicianLocation?.recorded_at ? (
                            <p className="mt-2 text-xs text-slate-500">
                                Posição do técnico registrada em {formatDateTime(technicianLocation.recorded_at)}
                            </p>
                        ) : null}
                    </div>
                ) : null}

                <h2 className="mt-6 text-sm font-semibold text-slate-800 dark:text-slate-200">Visitas</h2>
                <ul className="mt-3 space-y-3">
                    {visits.length === 0 ? (
                        <li className="rounded-lg border border-dashed border-slate-300 p-4 text-sm text-slate-500 dark:border-slate-600">
                            Nenhuma visita agendada para esta ordem de serviço.
                        </li>
                    ) : (
                        visits.map((visit) => (
                            <li
                                key={visit.sequence}
                                className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900"
                            >
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="text-sm font-medium text-slate-800 dark:text-slate-100">
                                        Visita {visit.sequence}
                                    </span>
                                    <StatusBadge value={visit.status} entityType="field_visit" />
                                </div>
                                {visit.scheduled_at ? (
                                    <p className="mt-2 text-sm text-slate-600 dark:text-slate-400">
                                        Agendada: {formatDateTime(visit.scheduled_at)}
                                    </p>
                                ) : null}
                                {visit.address_label ? (
                                    <p className="mt-1 text-sm text-slate-500 dark:text-slate-400">{visit.address_label}</p>
                                ) : null}
                                {visit.technician_name ? (
                                    <p className="mt-1 text-xs text-slate-500">Responsável: {visit.technician_name}</p>
                                ) : null}
                            </li>
                        ))
                    )}
                </ul>
            </div>
        </div>
    );
}
