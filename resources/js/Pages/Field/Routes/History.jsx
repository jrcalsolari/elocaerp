import FieldVisitsViewAssistant from '@/Components/Ai/FieldVisitsViewAssistant';
import AppShell from '@/Layouts/AppShell';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import FormSection from '@/Components/FormSection';
import { formatDate } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { MapContainer, Marker, Polyline, TileLayer } from 'react-leaflet';
import 'leaflet/dist/leaflet.css';
import { useMemo } from 'react';

export default function RouteHistory({
    points,
    technicians,
    since,
    selected_technician_id,
    gantt_date,
    gantt_segments = [],
    gps_quality,
    km_comparison,
}) {
    const positions = useMemo(
        () =>
            points
                .map((p) => {
                    const lat = Number(p.latitude);
                    const lng = Number(p.longitude);
                    if (!Number.isFinite(lat) || !Number.isFinite(lng)) {
                        return null;
                    }
                    return [lat, lng];
                })
                .filter(Boolean),
        [points],
    );

    const center = positions[0] ?? [-23.5505, -46.6333];

    return (
        <AppShell header="Histórico de rotas">
            <Head title="Histórico de rotas — Campo" />
            <div className="mx-auto max-w-7xl space-y-4 p-4">
                <div className="flex flex-wrap items-end gap-4 rounded-xl border border-gray-200/80 bg-white/80 px-4 py-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/40">
                    <FormField label="Dia" htmlFor="route-history-date" className="min-w-[10rem]">
                        <TextInput
                            id="route-history-date"
                            type="date"
                            className="block w-full"
                            value={gantt_date ?? ''}
                            onChange={(e) =>
                                router.get(route('field.routes.history'), {
                                    technician_id: selected_technician_id || undefined,
                                    gantt_date: e.target.value || undefined,
                                })
                            }
                        />
                    </FormField>
                    <FormField label="Colaborador" htmlFor="route-history-technician" className="min-w-[14rem] flex-1">
                        <Select
                            id="route-history-technician"
                            value={selected_technician_id ?? ''}
                            onChange={(e) =>
                                router.get(route('field.routes.history'), {
                                    technician_id: e.target.value || undefined,
                                    gantt_date,
                                })
                            }
                        >
                            <option value="">Todos os colaboradores</option>
                            {technicians.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.partner?.name ?? t.id}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                    <p className="pb-2 text-sm text-gray-500 dark:text-gray-400">
                        Pontos GPS desde <span className="font-medium text-gray-700 dark:text-gray-200">{formatDate(since)}</span>
                        {' · '}
                        <span className="tabular-nums">{points.length.toLocaleString('pt-BR')}</span> pontos
                    </p>
                </div>

                {gps_quality?.alert ? (
                    <p className="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        Mais de 15% dos pontos GPS têm precisão pior que 50 m (
                        {(gps_quality.ratio * 100).toFixed(1)}%). Revise permissões de localização no app.
                    </p>
                ) : null}

                {selected_technician_id && km_comparison ? (
                    <FormSection title="Km planejado vs realizado" description={`Dia ${formatDate(gantt_date)}`} collapsible={false}>
                        <dl className="grid gap-3 sm:grid-cols-3 text-sm">
                            <div>
                                <dt className="text-gray-500">Planejado (OSRM)</dt>
                                <dd className="text-lg font-semibold tabular-nums">{km_comparison.planned_km} km</dd>
                            </div>
                            <div>
                                <dt className="text-gray-500">Registrado (GPS)</dt>
                                <dd className="text-lg font-semibold tabular-nums">{km_comparison.actual_km} km</dd>
                            </div>
                            <div>
                                <dt className="text-gray-500">Desvio</dt>
                                <dd className="text-lg font-semibold tabular-nums">
                                    {km_comparison.deviation_pct != null ? `${km_comparison.deviation_pct}%` : '—'}
                                </dd>
                            </div>
                        </dl>
                    </FormSection>
                ) : null}

                {selected_technician_id && gantt_segments.length > 0 ? (
                    <FormSection title="Linha do tempo (Gantt)" description={`Visitas e deslocamentos — ${formatDate(gantt_date)}`} collapsible={false}>
                        <ul className="space-y-2 text-sm">
                            {gantt_segments.map((seg, i) => (
                                <li
                                    key={`${seg.type}-${i}`}
                                    className={`rounded-lg px-3 py-2 ${
                                        seg.type === 'visit'
                                            ? 'bg-indigo-50 text-indigo-950 dark:bg-indigo-950/40 dark:text-indigo-100'
                                            : 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-200'
                                    }`}
                                >
                                    {seg.type === 'visit' ? (
                                        <>
                                            <span className="font-medium">Visita</span> {seg.label ?? seg.visit_id?.slice(0, 8)}
                                        </>
                                    ) : (
                                        <span className="font-medium">Deslocamento entre visitas</span>
                                    )}
                                    <span className="ml-2 text-xs opacity-80">
                                        {seg.start?.slice(11, 16)} → {seg.end?.slice(11, 16)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </FormSection>
                ) : null}

                <FormSection
                    title="Trajeto no mapa"
                    description="Retenção conforme política Field — amostra até 5.000 pontos por consulta."
                    collapsible={false}
                >
                    <div className="h-[min(480px,65vh)] overflow-hidden border-t border-gray-200 dark:border-gray-700">
                        {positions.length === 0 ? (
                            <div className="flex h-full items-center justify-center px-4 text-sm text-gray-500 dark:text-gray-400">
                                Nenhum ponto GPS no período para o filtro selecionado.
                            </div>
                        ) : (
                            <MapContainer center={center} zoom={12} className="h-full w-full">
                                <TileLayer url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png" />
                                {positions.length > 1 ? (
                                    <Polyline positions={positions} color="#4f46e5" weight={4} />
                                ) : null}
                                {positions.slice(0, 1).map((pos, i) => (
                                    <Marker key={i} position={pos} />
                                ))}
                            </MapContainer>
                        )}
                    </div>
                </FormSection>
            </div>
            <FieldVisitsViewAssistant route="field.routes.history" reloadOnly={[]} />
        </AppShell>
    );
}
