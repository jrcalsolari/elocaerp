import CompactFormModal from '@/Components/CompactFormModal';
import { toCalendarDateInput } from '@/utils/datetime';
import FormField from '@/Components/Form/FormField';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import FieldDispatchMap from '@/Components/Field/FieldDispatchMap';
import { postJsonRoute } from '@/utils/postJsonRoute';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

function formatKm(meters) {
    if (!meters) {
        return '—';
    }

    return `${(meters / 1000).toFixed(1)} km`;
}

function formatDuration(seconds) {
    if (!seconds) {
        return '—';
    }
    const mins = Math.round(seconds / 60);
    if (mins < 60) {
        return `${mins} min`;
    }
    const h = Math.floor(mins / 60);
    const m = mins % 60;

    return `${h}h ${m}min`;
}

export default function RouteOptimizerWizard({ open, onClose, technicians = [], defaultDate, defaultTechnicianId }) {
    const [step, setStep] = useState(1);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [preview, setPreview] = useState(null);
    const [form, setForm] = useState({
        date: defaultDate ?? toCalendarDateInput(),
        technician_id: defaultTechnicianId ?? '',
        travel_profile: 'driving',
        start_depot: 'home',
        end_depot: 'home',
    });

    const mapVisits = useMemo(() => {
        if (!preview?.visits) {
            return [];
        }
        const order = preview.suggested_order ?? [];
        const byId = Object.fromEntries(preview.visits.map((v) => [v.id, v]));

        return order
            .map((id, index) => {
                const v = byId[id];
                if (!v || v.lat == null || v.lng == null) {
                    return null;
                }

                return {
                    id: v.id,
                    latitude: v.lat,
                    longitude: v.lng,
                    sequence: index + 1,
                    address_label: v.partner_name,
                };
            })
            .filter(Boolean);
    }, [preview]);

    const resetAndClose = () => {
        setStep(1);
        setPreview(null);
        setError('');
        onClose();
    };

    const runPreview = async () => {
        setLoading(true);
        setError('');
        try {
            const data = await postJsonRoute('field.routing.preview', {
                ...form,
                technician_id: form.technician_id || undefined,
            });
            setPreview(data);
            setStep(3);
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };

    const applyOrder = async () => {
        if (!preview) {
            return;
        }
        setLoading(true);
        setError('');
        try {
            await postJsonRoute('field.routing.apply', {
                date: preview.date,
                technician_id: form.technician_id,
                visit_ids: preview.suggested_order,
                assignments: preview.assignments ?? undefined,
            });
            router.reload({ preserveScroll: true });
            resetAndClose();
        } catch (e) {
            setError(e.message);
        } finally {
            setLoading(false);
        }
    };

    return (
        <CompactFormModal show={open} onClose={resetAndClose} title="Otimizar rota" maxWidth="xl">
            <div className="space-y-4">
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    Passo {step} de 3 — {step === 1 ? 'Dia e colaborador' : step === 2 ? 'Preferências' : 'Prévia e confirmação'}
                </p>

                {step === 1 && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Data" htmlFor="route-opt-date">
                            <TextInput
                                id="route-opt-date"
                                type="date"
                                value={form.date}
                                onChange={(e) => setForm((f) => ({ ...f, date: e.target.value }))}
                            />
                        </FormField>
                        <FormField label="Colaborador" htmlFor="route-opt-tech">
                            <Select
                                id="route-opt-tech"
                                value={form.technician_id}
                                onChange={(e) => setForm((f) => ({ ...f, technician_id: e.target.value }))}
                            >
                                <option value="">Selecione…</option>
                                {technicians.map((t) => (
                                    <option key={t.id} value={t.id}>
                                        {t.name}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                    </div>
                )}

                {step === 2 && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <FormField label="Partida" htmlFor="route-opt-start">
                            <Select
                                id="route-opt-start"
                                value={form.start_depot}
                                onChange={(e) => setForm((f) => ({ ...f, start_depot: e.target.value }))}
                            >
                                <option value="home">Ponto base do colaborador</option>
                                <option value="gps_last">Última posição GPS</option>
                            </Select>
                        </FormField>
                        <FormField label="Perfil de deslocamento" htmlFor="route-opt-profile">
                            <Select
                                id="route-opt-profile"
                                value={form.travel_profile}
                                onChange={(e) => setForm((f) => ({ ...f, travel_profile: e.target.value }))}
                            >
                                <option value="driving">Carro</option>
                                <option value="bicycle">Bicicleta</option>
                                <option value="foot">A pé</option>
                            </Select>
                        </FormField>
                        <p className="sm:col-span-2 text-xs text-gray-500 dark:text-gray-400">
                            Tráfego em tempo real não é aplicado pelo OSRM público; a estimativa usa velocidades médias da via.
                        </p>
                    </div>
                )}

                {step === 3 && preview && (
                    <div className="space-y-3">
                        <div className="flex flex-wrap gap-4 text-sm">
                            <span>
                                Distância: <strong>{formatKm(preview.metrics?.total_distance_m)}</strong>
                            </span>
                            <span>
                                Tempo: <strong>{formatDuration(preview.metrics?.total_duration_s)}</strong>
                            </span>
                            <span className="text-gray-500">Motor: {preview.metrics?.engine ?? '—'}</span>
                            {preview.usage ? (
                                <span className="text-gray-500">
                                    Cota: {preview.usage.used}/{preview.usage.quota}
                                </span>
                            ) : null}
                        </div>
                        {(preview.missing_coords?.length ?? 0) > 0 ? (
                            <p className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                                {preview.missing_coords.length === 1
                                    ? '1 visita sem geocódigo — permanece no fim da rota.'
                                    : `${preview.missing_coords.length} visitas sem geocódigo — permanecem no fim da rota.`}
                            </p>
                        ) : null}
                        <div className="h-64 overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                            <FieldDispatchMap visits={mapVisits} technicianLocations={[]} />
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 text-sm">
                            <div>
                                <p className="font-semibold text-gray-700 dark:text-gray-200">Ordem atual</p>
                                <ol className="mt-1 list-decimal pl-5 text-gray-600 dark:text-gray-300">
                                    {preview.current_order.map((id) => {
                                        const v = preview.visits?.find((x) => x.id === id);

                                        return <li key={id}>{v?.partner_name ?? id.slice(0, 8)}</li>;
                                    })}
                                </ol>
                            </div>
                            <div>
                                <p className="font-semibold text-gray-700 dark:text-gray-200">Ordem sugerida</p>
                                <ol className="mt-1 list-decimal pl-5 text-gray-600 dark:text-gray-300">
                                    {preview.suggested_order.map((id) => {
                                        const v = preview.visits?.find((x) => x.id === id);

                                        return <li key={id}>{v?.partner_name ?? id.slice(0, 8)}</li>;
                                    })}
                                </ol>
                            </div>
                        </div>
                    </div>
                )}

                {error ? <p className="text-sm text-red-600 dark:text-red-400">{error}</p> : null}

                <div className="flex flex-wrap justify-end gap-2 border-t border-gray-200 pt-4 dark:border-gray-700">
                    {step > 1 && step < 3 ? (
                        <SecondaryButton type="button" onClick={() => setStep((s) => s - 1)}>
                            Voltar
                        </SecondaryButton>
                    ) : null}
                    {step === 1 ? (
                        <PrimaryButton
                            type="button"
                            disabled={!form.technician_id}
                            onClick={() => setStep(2)}
                        >
                            Continuar
                        </PrimaryButton>
                    ) : null}
                    {step === 2 ? (
                        <PrimaryButton type="button" disabled={loading} onClick={runPreview}>
                            {loading ? 'Calculando…' : 'Ver prévia no mapa'}
                        </PrimaryButton>
                    ) : null}
                    {step === 3 ? (
                        <>
                            <SecondaryButton type="button" onClick={() => setStep(2)}>
                                Ajustar
                            </SecondaryButton>
                            <PrimaryButton
                                type="button"
                                disabled={loading || !preview?.changed}
                                onClick={applyOrder}
                            >
                                {loading ? 'Aplicando…' : 'Aplicar ordem'}
                            </PrimaryButton>
                        </>
                    ) : null}
                </div>
            </div>
        </CompactFormModal>
    );
}
