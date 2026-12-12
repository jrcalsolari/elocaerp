import { AGENT_FORM_TABS } from '@/Components/Automation/agentFormTabs';
import AgentObserveDeliveryFields from '@/Components/Automation/AgentObserveDeliveryFields';
import MarkdownInstructionField from '@/Components/Automation/MarkdownInstructionField';
import FormActions from '@/Components/Form/FormActions';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import TextInput from '@/Components/TextInput';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';

function detectIntent(text) {
    const lower = (text ?? '').toLowerCase();
    const internet = ['site', 'internet', 'google', 'página', 'notícia'].some((w) => lower.includes(w));
    const connection = ['api', 'webhook', 'enviar para', 'mande para', 'sistema externo', 'integração'].some((w) =>
        lower.includes(w),
    );

    return { internet, connection };
}

export default function AgentCreateModal({ show, onClose, autonomyOptions }) {
    const [panel, setPanel] = useState('brief');

    const form = useForm({
        name: '',
        instructions: '',
        autonomy: 'fix',
        observe_delivery: null,
    });

    const handleAutonomyChange = (nextAutonomy) => {
        form.setData((prev) => {
            const next = { ...prev, autonomy: nextAutonomy };
            if (nextAutonomy !== 'observe') {
                next.observe_delivery = null;
            } else if (next.observe_delivery == null) {
                next.observe_delivery = { enabled: false, audience: 'team', channels: ['in_app'] };
            }

            return next;
        });
    };

    const intentPreview = useMemo(() => detectIntent(form.data.instructions), [form.data.instructions]);

    const submit = (e) => {
        e.preventDefault();

        const instructions = (form.data.instructions ?? '').trim();
        if (instructions === '') {
            form.setError('instructions', 'Descreva o que o agente deve fazer.');
            setPanel('brief');

            return;
        }

        form.transform((data) => ({
            ...data,
            instructions,
        }));
        form.post(route('automation.agents.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setPanel('brief');
                onClose();
            },
        });
    };

    if (!show) {
        return null;
    }

    return (
        <FormModalLayout
            onClose={onClose}
            title="Novo agente"
            subtitle="Cargo reutilizável — vincule em um ou mais fluxos na aba Fluxos."
            icon="robot"
            zIndex={220}
            mainClassName="w-full max-w-none"
            headerActions={
                <FormActions
                    formId="automation-agent-create"
                    processing={form.processing}
                    onCancel={onClose}
                    submitLabel="Criar agente"
                />
            }
        >
            <form id="automation-agent-create" onSubmit={submit} className="flex min-h-0 w-full flex-1 flex-col">
                <div className="mb-4 max-w-xl border-b border-gray-200/80 pb-4 dark:border-gray-800">
                    <InputLabel value="Nome do cargo" />
                    <TextInput
                        className="mt-1 w-full"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        hasError={Boolean(form.errors.name)}
                        placeholder="Ex.: Conferente de vendas"
                    />
                    <InputError message={form.errors.name} className="mt-1" />
                </div>

                <ModuleTabsShell tabs={AGENT_FORM_TABS} activeTab={panel} onTabChange={setPanel}>
                    {panel === 'brief' && (
                        <div className="max-w-4xl space-y-2 pt-1">
                            <InputLabel value="O que ele deve fazer" />
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                Missão deste cargo em Markdown. Regras globais de execução são do sistema e não entram neste texto. O
                                gatilho fica no fluxo, não no cargo.
                            </p>
                            <MarkdownInstructionField
                                value={form.data.instructions}
                                onChange={(next) => form.setData('instructions', next)}
                                hasError={Boolean(form.errors.instructions)}
                                placeholder={`## Objetivo\nQuando uma **venda** ficar sem transportadora...\n\n- Use o padrão do cliente\n- Comente na timeline se não souber`}
                                minRows={14}
                                defaultMode="split"
                            />
                            <InputError message={form.errors.instructions} className="mt-1" />
                            {(intentPreview.internet || intentPreview.connection) && (
                                <IntentPreview intent={intentPreview} />
                            )}
                        </div>
                    )}

                    {panel === 'policy' && (
                        <div className="max-w-lg space-y-4 pt-1">
                            <div>
                                <InputLabel value="Nível de autonomia" />
                                <select
                                    className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900"
                                    value={form.data.autonomy}
                                    onChange={(e) => handleAutonomyChange(e.target.value)}
                                >
                                    {autonomyOptions.map((opt) => (
                                        <option key={opt.value} value={opt.value}>
                                            {opt.label}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            {form.data.autonomy === 'observe' && (
                                <AgentObserveDeliveryFields
                                    delivery={form.data.observe_delivery ?? { enabled: false, audience: 'team', channels: ['in_app'] }}
                                    onChange={(next) => form.setData('observe_delivery', next)}
                                    errors={form.errors}
                                />
                            )}
                        </div>
                    )}
                </ModuleTabsShell>
            </form>
        </FormModalLayout>
    );
}

function IntentPreview({ intent }) {
    return (
        <p className="rounded-lg border border-sky-200 bg-sky-50/80 px-3 py-2 text-xs text-sky-950 dark:border-sky-900 dark:bg-sky-950/30 dark:text-sky-100">
            {intent.internet && 'Parece precisar de acesso à internet. '}
            {intent.connection && 'Parece envolver API ou integração externa.'}
        </p>
    );
}