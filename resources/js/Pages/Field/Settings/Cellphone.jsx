import AppShell from '@/Layouts/AppShell';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { Head, useForm } from '@inertiajs/react';

const POLICY_TOGGLES = [
    { key: 'allow_create_service_order', label: 'Permitir criar O.S. no app' },
    { key: 'allow_create_customer', label: 'Permitir criar cliente no app' },
    { key: 'list_customers_on_mobile', label: 'Listar clientes no aplicativo' },
    { key: 'show_pending_tasks_menu', label: 'Menu tarefas pendentes' },
    { key: 'mobile_tickets_enabled', label: 'Chamados no app' },
    { key: 'require_location_on_visit', label: 'Exigir localização na visita' },
    { key: 'notify_geolocation_disabled', label: 'Alertar GPS desligado' },
    { key: 'allow_edit_custom_fields', label: 'Editar campos extras' },
    { key: 'update_visit_after_completed', label: 'Editar visita após concluída' },
    {
        key: 'auto_geofence_checkin',
        label: 'Check-in automático ao chegar',
        description: 'A visita passa de deslocamento para no local quando o colaborador entra no raio do endereço.',
    },
];

const WATERMARK_TOGGLES = [
    { key: 'address', label: 'Marca d’água: endereço' },
    { key: 'coordinates', label: 'Marca d’água: coordenadas' },
    { key: 'order_identifier', label: 'Marca d’água: nº O.S.' },
];

export default function CellphoneSettings({ defaults, tenant_policy, technicians }) {
    const form = useForm({
        tenant_policy: { ...defaults, ...tenant_policy },
    });

    const setPolicy = (key, value) => {
        form.setData('tenant_policy', {
            ...form.data.tenant_policy,
            [key]: value,
        });
    };

    const setWatermark = (key, value) => {
        const wm = { ...(form.data.tenant_policy.photo_watermark ?? {}) };
        wm[key] = value;
        setPolicy('photo_watermark', wm);
    };

    const submit = (event) => {
        event.preventDefault();
        form.put(route('field.settings.cellphone.tenant'), { preserveState: false });
    };

    return (
        <AppShell header="App celular">
            <Head title="App celular — Campo" />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-6 p-4">
                <FormSection
                    title="Permissões do aplicativo"
                    description="O que o colaborador pode fazer no aplicativo."
                >
                    <div className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        {POLICY_TOGGLES.map(({ key, label, description }) => (
                            <ToggleSwitch
                                key={key}
                                checked={Boolean(form.data.tenant_policy[key])}
                                onChange={(value) => setPolicy(key, value)}
                                label={label}
                                description={description}
                            />
                        ))}
                    </div>
                </FormSection>

                <FormSection title="Fotos (marca d’água)" description="Conteúdo sobreposto às imagens capturadas no app.">
                    <div className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        {WATERMARK_TOGGLES.map(({ key, label }) => (
                            <ToggleSwitch
                                key={key}
                                checked={Boolean(form.data.tenant_policy.photo_watermark?.[key])}
                                onChange={(value) => setWatermark(key, value)}
                                label={label}
                            />
                        ))}
                    </div>
                </FormSection>

                <FormSection title="Agenda" description="Quantos dias o colaborador pode ver na agenda do aplicativo.">
                    <div className="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <label className="text-sm font-medium text-gray-800 dark:text-gray-100">Dias de navegação na agenda</label>
                        <input
                            type="number"
                            min={1}
                            max={30}
                            className="mt-1 w-full max-w-xs rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                            value={form.data.tenant_policy.agenda_browse_days ?? 7}
                            onChange={(e) => setPolicy('agenda_browse_days', Number(e.target.value))}
                        />
                    </div>
                </FormSection>

                <div className="space-y-2">
                    {form.hasErrors && (
                        <p className="text-sm text-red-600">Não foi possível salvar. Verifique os campos e tente de novo.</p>
                    )}
                    <PrimaryButton type="submit" disabled={form.processing}>
                        Salvar
                    </PrimaryButton>
                </div>

                <FormSection
                    title="Exceções por colaborador"
                    description="Exceções por colaborador. O ajuste fica no cadastro de cada um."
                    collapsible
                    defaultOpen={technicians.length > 0}
                >
                    <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                        {technicians.length === 0 ? (
                            <li className="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Nenhum colaborador de campo ativo.</li>
                        ) : (
                            technicians.map((t) => (
                                <li key={t.id} className="flex items-center justify-between gap-4 px-4 py-3 text-sm">
                                    <span className="font-medium text-gray-900 dark:text-gray-100">{t.partner?.name ?? t.id}</span>
                                    <span className="text-gray-500 dark:text-gray-400">
                                        {t.mobile_policy ? 'Personalizado' : 'Padrão da empresa'}
                                    </span>
                                </li>
                            ))
                        )}
                    </ul>
                </FormSection>
            </form>
        </AppShell>
    );
}
