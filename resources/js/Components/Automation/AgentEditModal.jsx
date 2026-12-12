import { AGENT_FORM_TABS } from '@/Components/Automation/agentFormTabs';
import AgentObserveDeliveryFields from '@/Components/Automation/AgentObserveDeliveryFields';
import MarkdownInstructionField from '@/Components/Automation/MarkdownInstructionField';
import FormActions from '@/Components/Form/FormActions';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import TextInput from '@/Components/TextInput';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

function detectIntent(text) {
    const lower = (text ?? '').toLowerCase();
    const internet = ['site', 'internet', 'google', 'página', 'notícia'].some((w) => lower.includes(w));
    const connection = ['api', 'webhook', 'enviar para', 'mande para', 'sistema externo', 'integração'].some((w) =>
        lower.includes(w),
    );

    return { internet, connection };
}

export default function AgentEditModal({ show, agent, onClose, autonomyOptions }) {
    const [panel, setPanel] = useState('brief');

    const form = useForm({
        name: '',
        instructions: '',
        autonomy: 'fix',
        can_destructive: false,
        internet_access: false,
        needs_connection: false,
        observe_delivery: null,
    });

    useEffect(() => {
        if (!show || !agent) {
            return;
        }

        setPanel('brief');
        form.setData({
            name: agent.name ?? '',
            instructions: agent.instructions ?? '',
            autonomy: agent.autonomy ?? 'fix',
            can_destructive: Boolean(agent.can_destructive),
            internet_access: Boolean(agent.internet_access),
            needs_connection: Boolean(agent.needs_connection),
            observe_delivery: agent.observe_delivery ?? null,
        });
    }, [show, agent?.id]);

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
        if (!agent) {
            return;
        }

        form.put(route('automation.agents.update', agent.id), {
            preserveScroll: true,
            only: ['agents', 'flash'],
            onSuccess: onClose,
        });
    };

    if (!show || !agent) {
        return null;
    }

    const flowCount = agent.flow_usage_count ?? 0;

    return (
        <FormModalLayout
            onClose={onClose}
            title="Editar cargo"
            subtitle={agent.catalog_key ? 'Agente do catálogo — alterações ficam nesta empresa.' : 'Agente personalizado'}
            icon="pen-to-square"
            zIndex={220}
            mainClassName="w-full max-w-none"
            headerActions={
                <FormActions
                    formId="automation-agent-edit"
                    processing={form.processing}
                    onCancel={onClose}
                    submitLabel="Salvar cargo"
                />
            }
        >
            <form id="automation-agent-edit" onSubmit={submit} className="flex min-h-0 w-full flex-1 flex-col">

                <div className="mb-4 max-w-xl border-b border-gray-200/80 pb-4 dark:border-gray-800">
                    <InputLabel value="Nome do cargo" />
                    <TextInput
                        className="mt-1 w-full"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        hasError={Boolean(form.errors.name)}
                    />
                    <InputError message={form.errors.name} className="mt-1" />
                    {flowCount > 0 && (
                        <p className="mt-2 text-xs text-gray-500 dark:text-gray-400">
                            Usado em {flowCount} fluxo{flowCount === 1 ? '' : 's'}. Gatilhos e agenda ficam em Fluxos.
                        </p>
                    )}
                </div>

                <ModuleTabsShell tabs={AGENT_FORM_TABS} activeTab={panel} onTabChange={setPanel}>
                    {panel === 'brief' && (
                        <div className="max-w-4xl space-y-2 pt-1">
                            <InputLabel value="O que ele deve fazer" />
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                Missão deste cargo em Markdown. Regras de segurança e uso de ferramentas são aplicadas automaticamente pelo
                                sistema na execução — não aparecem aqui. Use <strong>Resultado</strong> na barra para conferir a leitura.
                            </p>
                            <MarkdownInstructionField
                                value={form.data.instructions}
                                onChange={(next) => form.setData('instructions', next)}
                                hasError={Boolean(form.errors.instructions)}
                                minRows={16}
                                defaultMode="source"
                                showLegend
                            />
                            <InputError message={form.errors.instructions} className="mt-1" />
                        </div>
                    )}

                    {panel === 'policy' && (
                        <div className="max-w-lg space-y-6 pt-1">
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

                            <ToggleSwitch
                                checked={form.data.can_destructive}
                                onChange={(v) => form.setData('can_destructive', v)}
                                label="Pode apagar e estornar"
                            />

                            <div className="space-y-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                                <p className="text-sm font-semibold text-gray-900 dark:text-white">Capacidades extras</p>
                                {(intentPreview.internet || intentPreview.connection) && (
                                    <p className="text-xs text-gray-500 dark:text-gray-400">
                                        O texto da missão sugere permissões — você pode ajustar manualmente.
                                    </p>
                                )}
                                <ToggleSwitch
                                    checked={form.data.internet_access}
                                    onChange={(v) => form.setData('internet_access', v)}
                                    label={form.data.internet_access ? 'Pesquisa na internet ligada' : 'Sem pesquisa na internet'}
                                />
                                {agent.internet_access_reason && (
                                    <p className="text-xs text-gray-600 dark:text-gray-300">{agent.internet_access_reason}</p>
                                )}
                                <ToggleSwitch
                                    checked={form.data.needs_connection}
                                    onChange={(v) => form.setData('needs_connection', v)}
                                    label={form.data.needs_connection ? 'Precisa de conexão API' : 'Não precisa de conexão'}
                                />
                                {agent.needs_connection_reason && (
                                    <p className="text-xs text-gray-600 dark:text-gray-300">{agent.needs_connection_reason}</p>
                                )}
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