import Icon from '@/Components/Icon';
import { resolveTabMeta } from '@/config/routeTabs';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { setAiFlowActive } from '@/utils/aiApi';
import { router } from '@inertiajs/react';
import { useState } from 'react';

/**
 * Cartão montado pelo sistema depois que o usuário confirmou a proposta: agente e fluxo nascem desligados
 * e podem ser ligados aqui mesmo ("Ativar agora"), com a permissão de ligar e desligar da Central.
 */
export default function AgentCreatedBlock({ block }) {
    const { openTab } = useWorkspaceTabs();
    const [enabled, setEnabled] = useState(Boolean(block.enabled));
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const recurring = block.kind === 'recurring';

    const toggle = async () => {
        setBusy(true);
        setError(null);

        try {
            const result = await setAiFlowActive(block.flow_id, ! enabled);
            setEnabled(Boolean(result.enabled));
        } catch (err) {
            setError(err?.response?.data?.message || 'Não foi possível alterar o fluxo agora.');
        } finally {
            setBusy(false);
        }
    };

    const openCentral = () => {
        const meta = resolveTabMeta('automation.agents.index');
        openTab({ route: 'automation.agents.index', title: meta.title, icon: meta.icon });
        router.visit(route('automation.agents.index'), { preserveState: false });
    };

    return (
        <article className="space-y-2 rounded-xl border border-emerald-200 bg-emerald-50/50 p-3 dark:border-emerald-900 dark:bg-emerald-950/30">
            <div className="flex items-start gap-2">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-emerald-600 text-white">
                    <Icon name="robot" className="text-xs" />
                </span>
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{block.agent_name}</p>
                    <p className="text-xs text-gray-600 dark:text-gray-300">
                        Fluxo “{block.flow_name}” ·{' '}
                        <span className={enabled ? 'font-semibold text-emerald-700 dark:text-emerald-300' : 'font-semibold text-gray-500'}>
                            {enabled ? 'ligado' : 'desligado'}
                        </span>
                        {block.ran_once && ' · já rodou uma vez'}
                    </p>
                </div>
            </div>

            <div className="flex flex-wrap items-center gap-2">
                {recurring && block.can_toggle && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={toggle}
                        className={`inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold shadow-sm transition disabled:opacity-60 ${
                            enabled
                                ? 'border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200'
                                : 'bg-emerald-600 text-white hover:bg-emerald-500'
                        }`}
                    >
                        <Icon name={enabled ? 'pause' : 'play'} className="text-[10px]" />
                        {enabled ? 'Desligar' : 'Ativar agora'}
                    </button>
                )}
                <button
                    type="button"
                    onClick={openCentral}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-xs font-medium text-gray-700 transition hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200"
                >
                    <Icon name="arrow-up-right-from-square" className="text-[10px]" />
                    Abrir na Central
                </button>
                {error && <span className="text-xs text-red-600">{error}</span>}
            </div>
            {recurring && ! block.can_toggle && (
                <p className="text-[11px] text-gray-500">Para ligar, peça a quem tem permissão de ligar e desligar fluxos na Central.</p>
            )}
        </article>
    );
}
