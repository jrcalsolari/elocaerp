import FieldVisitsViewAssistant from '@/Components/Ai/FieldVisitsViewAssistant';
import AppShell from '@/Layouts/AppShell';
import FormField from '@/Components/Form/FormField';
import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import FieldDispatchMap from '@/Components/Field/FieldDispatchMap';
import RouteOptimizerWizard from '@/Pages/Field/Dispatch/Partials/RouteOptimizerWizard';
import ControlPanelViewTabs from '@/Pages/Field/ControlPanel/Partials/ControlPanelViewTabs';
import PrimaryButton from '@/Components/PrimaryButton';
import { Head, Link, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function ControlPanelIndex({ date, view, visits, metrics, routing_quota, technicians = [], statusEntity }) {
    const [wizardOpen, setWizardOpen] = useState(false);
    const setView = (next) => {
        router.get(route('field.control-panel.index'), { date, view: next }, { preserveState: true });
    };

    const mapVisits = useMemo(
        () =>
            visits.map((v) => ({
                id: v.id,
                latitude: v.latitude ?? v.address?.latitude,
                longitude: v.longitude ?? v.address?.longitude,
                service_order_number: v.service_order?.number,
                sequence: v.sequence,
                technician_name: v.responsible_technician?.partner?.name,
                address_label: [v.address?.street, v.address?.city].filter(Boolean).join(', ') || null,
            })),
        [visits],
    );

    return (
        <AppShell header="Painel de controle">
            <Head title="Painel de controle — Campo" />
            <div className="mx-auto max-w-7xl space-y-4 p-4">
                <div className="flex flex-wrap items-end gap-4 rounded-xl border border-gray-200/80 bg-white/80 px-4 py-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/40">
                    <FormField label="Dia da operação" htmlFor="control-panel-date" className="min-w-[10rem]">
                        <TextInput
                            id="control-panel-date"
                            type="date"
                            className="block w-full"
                            value={date}
                            onChange={(e) =>
                                router.get(route('field.control-panel.index'), { date: e.target.value, view }, { preserveState: true })
                            }
                        />
                    </FormField>
                    <p className="pb-2 text-sm text-gray-500 dark:text-gray-400">
                        Cota roteirização: {routing_quota.used ?? 0}/{routing_quota.quota ?? routing_quota.simple_monthly_quota}{' '}
                        usadas · {routing_quota.remaining ?? '—'} restantes ·{' '}
                        <Link
                            href={route('field.settings.modules')}
                            className="font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                        >
                            Módulos contratados
                        </Link>
                    </p>
                    <PrimaryButton type="button" className="mb-0.5" onClick={() => setWizardOpen(true)}>
                        Otimizar rota
                    </PrimaryButton>
                </div>
                <RouteOptimizerWizard
                    open={wizardOpen}
                    onClose={() => setWizardOpen(false)}
                    technicians={technicians}
                    defaultDate={date}
                />

                <div className="grid gap-3 sm:grid-cols-3">
                    <MetricCard label="Em aberto" value={metrics.scheduled} icon="calendar-day" tone="sky" />
                    <MetricCard label="Concluídas" value={metrics.completed} icon="circle-check" tone="emerald" />
                    <MetricCard label="Impedidas" value={metrics.impeded} icon="triangle-exclamation" tone="orange" />
                </div>

                <ControlPanelViewTabs view={view} onChange={setView} />

                <div className="overflow-hidden rounded-xl border border-gray-200/80 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    {view === 'main' && (
                        <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                            {visits.length === 0 ? (
                                <li>
                                    <EmptyDay />
                                </li>
                            ) : (
                                visits.map((v) => (
                                    <li key={v.id} className="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                                        <div className="min-w-0">
                                            <p className="font-medium text-gray-900 dark:text-gray-100">
                                                O.S. {v.service_order?.number ?? '—'}
                                                <span className="ml-1 font-normal text-gray-500">#{v.sequence ?? '—'}</span>
                                            </p>
                                            <p className="text-gray-500 dark:text-gray-400">
                                                {v.responsible_technician?.partner?.name ?? 'Técnico'}
                                            </p>
                                        </div>
                                        <StatusBadge entityType={statusEntity} value={v.status} />
                                    </li>
                                ))
                            )}
                        </ul>
                    )}
                    {view === 'list' && (
                        <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                            {visits.length === 0 ? (
                                <li>
                                    <EmptyDay />
                                </li>
                            ) : null}
                            {visits.map((v) => (
                                <li key={v.id} className="flex items-center justify-between gap-3 px-4 py-2.5 text-sm">
                                    <span className="text-gray-900 dark:text-gray-100">
                                        #{v.sequence ?? '—'} {v.activity_type?.name}
                                    </span>
                                    <StatusBadge entityType={statusEntity} value={v.status} />
                                </li>
                            ))}
                        </ul>
                    )}
                    {view === 'gantt' && (
                        <div className="space-y-2 p-4">
                            {visits.length === 0 ? <EmptyDay /> : null}
                            {visits.map((v) => (
                                <div key={v.id} className="flex items-center gap-2 text-sm">
                                    <span className="w-16 shrink-0 tabular-nums text-gray-500 dark:text-gray-400">
                                        {v.scheduled_at
                                            ? new Date(v.scheduled_at).toLocaleTimeString('pt-BR', {
                                                  hour: '2-digit',
                                                  minute: '2-digit',
                                              })
                                            : '—'}
                                    </span>
                                    <div
                                        className="h-7 flex-1 truncate rounded-lg bg-indigo-100 px-2 text-xs leading-7 text-indigo-900 dark:bg-indigo-950/60 dark:text-indigo-100"
                                        style={{ maxWidth: `${Math.min(100, 40 + (v.sequence ?? 1) * 8)}%` }}
                                    >
                                        {v.service_order?.number ?? v.activity_type?.name}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                    {view === 'map' && (
                        visits.length === 0 ? (
                            <EmptyDay />
                        ) : (
                            <div className="h-[min(420px,60vh)] w-full">
                                <FieldDispatchMap visits={mapVisits} technicianLocations={[]} />
                            </div>
                        )
                    )}
                </div>
            </div>
            <FieldVisitsViewAssistant route="field.control-panel.index" reloadOnly={['visits', 'metrics', 'technicians']} />
        </AppShell>
    );
}

const metricTones = {
    sky: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300',
    emerald: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
    orange: 'bg-orange-100 text-orange-600 dark:bg-orange-950 dark:text-orange-300',
};

function EmptyDay() {
    return (
        <p className="px-4 py-8 text-center text-sm text-gray-500 dark:text-gray-400">
            Nenhuma visita agendada para este dia.
        </p>
    );
}

function MetricCard({ label, value, icon, tone }) {
    return (
        <div className="flex items-center gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <span
                className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm ${metricTones[tone] ?? metricTones.sky}`}
            >
                <Icon name={icon} className="text-base" />
            </span>
            <div>
                <p className="text-sm font-medium text-slate-500 dark:text-slate-400">{label}</p>
                <p className="text-3xl font-semibold tabular-nums leading-none text-slate-900 dark:text-white">
                    {Number(value ?? 0).toLocaleString('pt-BR')}
                </p>
            </div>
        </div>
    );
}
