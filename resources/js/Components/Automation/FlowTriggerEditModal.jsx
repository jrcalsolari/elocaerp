import AutomationSchedulePicker from '@/Components/Automation/AutomationSchedulePicker';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { useTriggerCatalog } from '@/Components/Automation/TriggerCatalogContext';
import { describeTriggerConfig } from '@/config/automationLabels';
import { normalizeTriggerConfig } from '@/config/automationSchedule';
import FormActions from '@/Components/Form/FormActions';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { useForm } from '@inertiajs/react';
import { useMemo } from 'react';

const FORM_ID = 'automation-flow-trigger-edit';

export default function FlowTriggerEditModal({ show, flow, onClose }) {
    if (!show || !flow) {
        return null;
    }

    return <FlowTriggerEditForm key={flow.id} flow={flow} onClose={onClose} />;
}

function FlowTriggerEditForm({ flow, onClose }) {
    const form = useForm({
        trigger_config: normalizeTriggerConfig(flow.trigger_config ?? {}),
        enabled: Boolean(flow.enabled),
    });

    const { eventLabels } = useTriggerCatalog();
    const summary = useMemo(
        () => describeTriggerConfig(form.data.trigger_config, eventLabels),
        [form.data.trigger_config, eventLabels],
    );

    const submit = (e) => {
        e.preventDefault();
        if (!flow) {
            return;
        }

        form.transform((data) => ({
            trigger_config: normalizeTriggerConfig(data.trigger_config),
            enabled: data.enabled,
        }));

        form.put(route('automation.flows.update', flow.id), {
            preserveScroll: true,
            only: ['flows', 'flash'],
            onSuccess: onClose,
        });
    };

    return (
        <FormModalLayout
            onClose={onClose}
            title="Gatilho do fluxo"
            subtitle={flow.name}
            icon="bolt"
            zIndex={230}
            headerActions={
                <FormActions
                    formId={FORM_ID}
                    processing={form.processing}
                    onCancel={onClose}
                    submitLabel="Salvar gatilho"
                />
            }
        >
            <form id={FORM_ID} onSubmit={submit} className="flex flex-col gap-4">
                <p className="rounded-xl border border-amber-200/80 bg-amber-50/80 px-3 py-2 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                    Resumo: {summary}
                </p>

                <ToggleSwitch
                    checked={form.data.enabled}
                    onChange={(v) => form.setData('enabled', v)}
                    label={form.data.enabled ? 'Fluxo ligado' : 'Fluxo desligado'}
                />

                {!form.data.enabled ? (
                    <p className="rounded-xl border border-amber-200/80 bg-amber-50/80 px-3 py-2 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-100">
                        Com o fluxo desligado, horários e intervalos não executam. &quot;Executar agora&quot; na aba Fluxos
                        continua disponível para teste.
                    </p>
                ) : null}

                <AutomationSchedulePicker
                    value={form.data.trigger_config}
                    onChange={(next) => form.setData('trigger_config', next)}
                    errors={form.errors}
                    variant="plain"
                    showHeading
                />
            </form>
        </FormModalLayout>
    );
}