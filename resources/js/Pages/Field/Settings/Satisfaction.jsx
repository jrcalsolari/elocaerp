import AppShell from '@/Layouts/AppShell';
import FormSection from '@/Components/FormSection';
import PrimaryButton from '@/Components/PrimaryButton';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { Head, useForm } from '@inertiajs/react';

export default function SatisfactionSettings({ settings }) {
    const form = useForm({
        enabled: settings.enabled ?? true,
        auto_email_on_visit_completed: settings.auto_email_on_visit_completed ?? true,
        auto_email_visit_report: settings.auto_email_visit_report ?? true,
    });

    const submit = (event) => {
        event.preventDefault();
        form.put(route('field.settings.satisfaction.update'));
    };

    return (
        <AppShell header="Satisfação pós-visita">
            <Head title="Satisfação — Campo" />
            <form onSubmit={submit} className="mx-auto max-w-3xl space-y-6 p-4">
                <FormSection
                    title="Pesquisa e disparo automático"
                    description="Link de avaliação e e-mail enviados ao cliente quando a visita é concluída."
                >
                    <div className="space-y-4 rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <ToggleSwitch
                            checked={Boolean(form.data.enabled)}
                            onChange={(value) => form.setData('enabled', value)}
                            label="Pesquisa de satisfação ativa"
                            description="Desliga a pesquisa e os e-mails automáticos depois que a visita é concluída."
                        />
                        <ToggleSwitch
                            checked={Boolean(form.data.auto_email_on_visit_completed)}
                            onChange={(value) => form.setData('auto_email_on_visit_completed', value)}
                            label="Enviar link de avaliação ao concluir visita"
                            description="E-mail ao cliente com o link de avaliação, quando o cadastro tiver e-mail."
                        />
                        <ToggleSwitch
                            checked={Boolean(form.data.auto_email_visit_report)}
                            onChange={(value) => form.setData('auto_email_visit_report', value)}
                            label="Incluir link de acompanhamento no e-mail"
                            description="O e-mail também leva o cliente à página de acompanhamento da ordem de serviço."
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
