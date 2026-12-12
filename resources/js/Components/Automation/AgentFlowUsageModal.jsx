import Icon from '@/Components/Icon';
import FormModalLayout from '@/Layouts/FormModalLayout';

function FlowStatus({ enabled }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold ${
                enabled
                    ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200'
                    : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'
            }`}
        >
            <span className={`h-1.5 w-1.5 rounded-full ${enabled ? 'bg-emerald-500' : 'bg-gray-400'}`} />
            {enabled ? 'Ligado' : 'Desligado'}
        </span>
    );
}

export default function AgentFlowUsageModal({ show, agent, onClose, onOpenFlow }) {
    if (!show || !agent) {
        return null;
    }

    const flows = agent.flows_using ?? [];
    const enabledCount = flows.filter((f) => f.enabled).length;

    return (
        <FormModalLayout
            title={`Fluxos — ${agent.name}`}
            subtitle={
                flows.length === 0
                    ? 'Este cargo ainda não aparece em nenhum diagrama.'
                    : `${flows.length} fluxo${flows.length === 1 ? '' : 's'} · ${enabledCount} ligado${enabledCount === 1 ? '' : 's'}`
            }
            icon="diagram-project"
            tone="indigo"
            onClose={onClose}
            mainClassName="min-h-0 overflow-y-auto px-4 py-4 sm:px-6"
            actions={
                <button
                    type="button"
                    onClick={onClose}
                    className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    Fechar
                </button>
            }
        >
            {flows.length === 0 ? (
                <div className="flex flex-col items-center gap-2 py-12 text-center">
                    <Icon name="diagram-project" className="h-10 w-10 text-gray-300" />
                    <p className="text-sm text-gray-600 dark:text-gray-400">
                        Adicione um bloco Agente na aba Fluxos e selecione este cargo. O mesmo cargo pode participar de vários
                        fluxos ao mesmo tempo.
                    </p>
                </div>
            ) : (
                <ul className="space-y-2">
                    {flows.map((flow) => (
                        <li
                            key={flow.id}
                            className="flex flex-col gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700 dark:bg-gray-900"
                        >
                            <div className="min-w-0">
                                <p className="truncate font-medium text-gray-900 dark:text-white">{flow.name}</p>
                                <div className="mt-1 flex flex-wrap items-center gap-2">
                                    <FlowStatus enabled={Boolean(flow.enabled)} />
                                    {flow.is_primary ? (
                                        <span className="text-xs text-indigo-600 dark:text-indigo-300">Fluxo padrão do cargo</span>
                                    ) : null}
                                </div>
                            </div>
                            {onOpenFlow ? (
                                <button
                                    type="button"
                                    onClick={() => onOpenFlow(flow.id)}
                                    className="shrink-0 rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-800 hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100"
                                >
                                    Abrir na aba Fluxos
                                </button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            )}

            <p className="mt-6 text-xs text-gray-500 dark:text-gray-400">
                Quem liga ou desliga a automação é cada fluxo, na edição do gatilho. Um cargo pode estar em vários fluxos; estados
                diferentes (ligado em um, desligado em outro) são normais.
            </p>
        </FormModalLayout>
    );
}