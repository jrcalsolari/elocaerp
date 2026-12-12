import AppShell from '@/Layouts/AppShell';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { Head, useForm } from '@inertiajs/react';

export default function Modules({
    catalog,
    enabled,
    maxTechnicianLicenses = 999,
    activeLicenses = 0,
    masterMaxTechnicianLicenses = null,
    mobileSettings = {},
}) {
    const form = useForm({
        modules: { ...enabled },
        max_technician_licenses: maxTechnicianLicenses,
        check_in_radius_m: mobileSettings.check_in_radius_m ?? 300,
        enforce_completion_checklist: mobileSettings.enforce_completion_checklist ?? true,
        allow_reorder_agenda: mobileSettings.allow_reorder_agenda ?? false,
        allow_out_of_order_start: mobileSettings.allow_out_of_order_start ?? true,
        allow_photo_gallery: mobileSettings.allow_photo_gallery ?? true,
    });

    const submit = (event) => {
        event.preventDefault();
        form.put(route('field.settings.modules.update'));
    };

    return (
        <AppShell header="Módulos de serviços de campo">
            <Head title="Módulos Field" />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-6 p-4">
                <FormSection title="Módulos contratáveis" description="Ative capacidades Field sem duplicar cadastros do ERP (estoque, parceiros, SLA).">
                    <ul className="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white dark:divide-gray-700 dark:border-gray-700 dark:bg-gray-900">
                        {catalog.map((module) => (
                            <li key={module.key} className="flex items-start justify-between gap-4 px-4 py-3">
                                <div>
                                    <p className="font-medium text-gray-900 dark:text-gray-100">{module.label}</p>
                                    <p className="text-sm text-gray-500 dark:text-gray-400">{module.description}</p>
                                </div>
                                <ToggleSwitch
                                    checked={Boolean(form.data.modules[module.key])}
                                    onChange={(value) => form.setData('modules', { ...form.data.modules, [module.key]: value })}
                                    aria-label={module.label}
                                />
                            </li>
                        ))}
                    </ul>
                </FormSection>
                <FormSection
                    title="Licenças de colaboradores"
                    description={
                        masterMaxTechnicianLicenses != null
                            ? `Ativas: ${activeLicenses}. Teto da plataforma: ${masterMaxTechnicianLicenses}.`
                            : `Ativas: ${activeLicenses}`
                    }
                >
                    <label className="text-sm font-medium">Limite de licenças Field</label>
                    <input
                        type="number"
                        min={0}
                        max={masterMaxTechnicianLicenses ?? undefined}
                        className="mt-1 w-full max-w-xs rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                        value={form.data.max_technician_licenses}
                        onChange={(e) => form.setData('max_technician_licenses', Number(e.target.value))}
                    />
                    {form.errors.max_technician_licenses && (
                        <p className="mt-1 text-sm text-red-600">{form.errors.max_technician_licenses}</p>
                    )}
                </FormSection>
                <FormSection
                    title="Aplicativos do colaborador e do gestor"
                    description="Regras do aplicativo do colaborador e do gestor."
                >
                    <div className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <div>
                            <label className="text-sm font-medium">Raio de check-in (metros)</label>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                Distância de referência ao endereço ao iniciar atendimento (50–2000 m).
                            </p>
                            <input
                                type="number"
                                min={50}
                                max={2000}
                                className="mt-1 w-full max-w-xs rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                                value={form.data.check_in_radius_m}
                                onChange={(e) => form.setData('check_in_radius_m', Number(e.target.value))}
                            />
                            {form.errors.check_in_radius_m && (
                                <p className="mt-1 text-sm text-red-600">{form.errors.check_in_radius_m}</p>
                            )}
                        </div>
                        <ToggleSwitch
                            checked={Boolean(form.data.enforce_completion_checklist)}
                            onChange={(value) => form.setData('enforce_completion_checklist', value)}
                            label="Exigir checklist ao concluir visita"
                            description="Bloqueia conclusão no ERP se faltar formulário obrigatório."
                        />
                        <ToggleSwitch
                            checked={Boolean(form.data.allow_reorder_agenda)}
                            onChange={(value) => form.setData('allow_reorder_agenda', value)}
                            label="Permitir reordenar agenda no app"
                            description="O colaborador pode mudar a ordem das visitas na agenda do aplicativo."
                        />
                        <ToggleSwitch
                            checked={Boolean(form.data.allow_out_of_order_start)}
                            onChange={(value) => form.setData('allow_out_of_order_start', value)}
                            label="Permitir iniciar visita fora da ordem"
                            description="Se desligado, só a próxima visita da agenda pode ir para deslocamento/andamento."
                        />
                        <ToggleSwitch
                            checked={Boolean(form.data.allow_photo_gallery)}
                            onChange={(value) => form.setData('allow_photo_gallery', value)}
                            label="Permitir galeria de fotos no app"
                            description="Se desligado, as fotos só podem ser tiradas pela câmera."
                        />
                    </div>
                </FormSection>
                <PrimaryButton type="submit" disabled={form.processing}>
                    Salvar
                </PrimaryButton>
            </form>
        </AppShell>
    );
}
