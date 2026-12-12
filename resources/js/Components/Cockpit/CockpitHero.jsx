import SecondaryButton from '@/Components/SecondaryButton';
import { findCockpitTab } from '@/config/cockpitTabs';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';

function formatLoadedAt(value) {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return date.toLocaleString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}

const tabSubtitles = {
    geral: 'Visão consolidada do dia — financeiro, locação e cadastros.',
    comercial: 'Pipeline comercial: orçamentos, propostas e negociações.',
    vendas: 'Performance de vendas e devoluções em aberto.',
    locacoes: 'Locações ativas, vencimentos e pendências operacionais.',
    financeiro: 'Contas a receber e pagar por situação.',
    os: 'Prazos, prioridades e faturamento de ordens de serviço.',
    operacao: 'Envios, retornos e vistorias em andamento.',
    estoque: 'Saldo, reservas e movimentações recentes.',
    compras: 'Cotações e pedidos de compra abertos.',
    fiscal: 'Emissão fiscal e ciclos de faturamento.',
    atendimentos: 'Chamados abertos e SLA violado.',
};

export default function CockpitHero({
    tabId = 'geral',
    loadedAt = null,
    connected = false,
    enabled = false,
    refreshing = false,
    onRefresh,
}) {
    const tab = findCockpitTab(tabId);
    const subtitle = tabSubtitles[tabId] ?? 'Indicadores operacionais em tempo real.';
    const updatedLabel = formatLoadedAt(loadedAt);
    const { isActive } = useWorkspaceTabScope();
    const HeadingTag = isActive ? 'h1' : 'p';

    return (
        <div className="relative overflow-hidden rounded-2xl border border-indigo-200/60 bg-gradient-to-br from-indigo-600 via-violet-600 to-sky-500 p-5 text-white shadow-lg shadow-indigo-500/20 dark:border-indigo-900/40">
            <div className="pointer-events-none absolute -right-8 -top-8 h-40 w-40 rounded-full bg-white/10 blur-2xl" />
            <div className="pointer-events-none absolute -bottom-10 left-1/3 h-32 w-32 rounded-full bg-sky-300/20 blur-2xl" />

            <div className="relative flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                <div className="min-w-0">
                    <div className="flex items-center gap-3">
                        <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-white/15 backdrop-blur-sm">
                            <i className={`fa-solid fa-${tab.icon} text-lg`} aria-hidden />
                        </span>
                        <div>
                            <p className="text-xs font-medium uppercase tracking-wider text-indigo-100/90">
                                Cockpit
                            </p>
                            <HeadingTag className="text-xl font-bold tracking-tight sm:text-2xl">
                                {tab.label}
                            </HeadingTag>
                        </div>
                    </div>
                    <p className="mt-2 max-w-2xl text-sm text-indigo-50/90">
                        {subtitle}
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2 text-xs">
                        {enabled && (
                            <span className="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 backdrop-blur-sm">
                                <span className={`h-1.5 w-1.5 rounded-full ${connected ? 'bg-emerald-300' : 'bg-white/50'}`} />
                                {connected ? 'Tempo real' : 'Offline'}
                            </span>
                        )}
                        {updatedLabel && (
                            <span className="rounded-full bg-white/10 px-2.5 py-1 backdrop-blur-sm">
                                Atualizado {updatedLabel}
                            </span>
                        )}
                    </div>
                </div>

                <div className="shrink-0">
                    <SecondaryButton
                        type="button"
                        icon="rotate"
                        onClick={onRefresh}
                        disabled={refreshing}
                        className="border-white/20 bg-white/10 text-white hover:bg-white/20"
                    >
                        Atualizar
                    </SecondaryButton>
                </div>
            </div>
        </div>
    );
}
