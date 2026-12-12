import Icon from '@/Components/Icon';
import ResizableSplit from '@/Components/ResizableSplit';
import AppShell from '@/Layouts/AppShell';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useListLoading } from '@/hooks/useListLoading';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { formatMoney } from '@/utils/money';
import { openExport } from '@/utils/openExport';
import { DailyBalanceChart, ProjectionChart, WeeklyFlowChart } from './CashFlowCharts';
import CashFlowListAssistant from '@/Components/Ai/CashFlowListAssistant';

const KPI_CARDS = [
    { key: 'opening', label: 'Saldo inicial', icon: 'dollar-sign', iconClass: 'bg-emerald-50 text-emerald-600', valueClass: 'text-gray-900' },
    { key: 'inflow', label: 'Entradas', icon: 'arrow-trend-up', iconClass: 'bg-sky-50 text-sky-600', valueClass: 'text-gray-900' },
    { key: 'outflow', label: 'Saídas', icon: 'arrow-trend-down', iconClass: 'bg-rose-50 text-rose-600', valueClass: 'text-gray-900', invertDelta: true },
    { key: 'closing', label: 'Saldo final', icon: 'equals', iconClass: 'bg-violet-50 text-violet-600', valueClass: 'text-gray-900' },
    { key: 'projected', label: 'Saldo projetado', icon: 'chart-line', iconClass: 'bg-emerald-50 text-emerald-600', valueClass: 'text-emerald-600' },
];

function formatRatio(value) {
    if (value == null) {
        return '—';
    }

    return `${Number(value).toLocaleString('pt-BR', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}x`;
}

function Delta({ delta, invert = false }) {
    if (!delta) {
        return null;
    }

    const up = delta.direction === 'up';
    const favorable = invert ? !up : up;

    return (
        <p className={`mt-1 flex items-center gap-1 text-[11px] font-medium ${favorable ? 'text-emerald-600' : 'text-rose-600'}`}>
            <Icon name={up ? 'arrow-up' : 'arrow-down'} className="text-[9px]" />
            <span>{delta.percent != null ? `${up ? '+' : '−'}${delta.percent}%` : 'novo'}</span>
            <span className="font-normal text-gray-400">{delta.label}</span>
        </p>
    );
}

function Panel({ title, subtitle, action, children, className = '' }) {
    return (
        <section className={`rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900 ${className}`}>
            <div className="mb-3 flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{title}</h2>
                    {subtitle && <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{subtitle}</p>}
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

function FilterSelect({ label, value, onChange, children }) {
    return (
        <label className="min-w-[10.5rem] flex-1 text-[11px] font-medium text-gray-500 dark:text-gray-400">
            {label}
            <select
                value={value}
                onChange={(event) => onChange(event.target.value)}
                className="mt-1 block w-full rounded-lg border-gray-200 bg-white py-2 text-sm font-normal text-gray-800 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
            >
                {children}
            </select>
        </label>
    );
}

export default function Index({ dashboard, exportHref = null }) {
    const { openTab } = useWorkspaceTabs();
    const { loading } = useListLoading(['dashboard', 'exportHref']);
    const filters = dashboard?.filters ?? {};
    const [month, setMonth] = useState(filters.month ?? '');
    const [tableMaximized, setTableMaximized] = useState(false);
    const [accountId, setAccountId] = useState(filters.financial_account_id ?? '');
    const [branchId, setBranchId] = useState(filters.branch_id ?? '');
    const [costCenterId, setCostCenterId] = useState(filters.cost_center_id ?? '');
    const [scenario, setScenario] = useState(filters.scenario ?? 'realizado');

    useEffect(() => {
        setMonth(filters.month ?? '');
        setAccountId(filters.financial_account_id ?? '');
        setBranchId(filters.branch_id ?? '');
        setCostCenterId(filters.cost_center_id ?? '');
        setScenario(filters.scenario ?? 'realizado');
    }, [filters.month, filters.financial_account_id, filters.branch_id, filters.cost_center_id, filters.scenario]);

    const apply = (next = {}) => {
        const payload = {
            month,
            scenario,
            financial_account_id: accountId,
            branch_id: branchId,
            cost_center_id: costCenterId,
            ...next,
        };

        setMonth(payload.month ?? '');
        setScenario(payload.scenario ?? 'realizado');
        setAccountId(payload.financial_account_id ?? '');
        setBranchId(payload.branch_id ?? '');
        setCostCenterId(payload.cost_center_id ?? '');

        reloadListData(payload, ['dashboard', 'exportHref', 'currentView']);
    };

    const kpis = dashboard?.kpis ?? {};
    const options = dashboard?.options ?? {};
    const movements = dashboard?.movements?.rows ?? [];
    const healthClass = {
        Saudável: 'text-emerald-600',
        Atenção: 'text-amber-600',
        Crítico: 'text-rose-600',
    }[kpis.liquidity?.health] ?? 'text-gray-500';

    return (
        <>
            <Head title="Fluxo de caixa" />
            <AppShell>
                <div className={loading ? 'opacity-70' : ''}>
                    <div className="mb-4 flex flex-col gap-3 rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900 lg:flex-row lg:items-end">
                        <label className="min-w-[10.5rem] text-[11px] font-medium text-gray-500 dark:text-gray-400">
                            Período
                            <input
                                type="month"
                                value={month}
                                onChange={(event) => apply({ month: event.target.value })}
                                className="mt-1 block w-full rounded-lg border-gray-200 bg-white py-2 text-sm font-normal text-gray-800 shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                            />
                        </label>
                        <FilterSelect label="Conta bancária" value={accountId} onChange={(value) => apply({ financial_account_id: value })}>
                            <option value="">Todas as contas</option>
                            {(options.accounts ?? []).map((account) => (
                                <option key={account.id} value={account.id}>{account.name}</option>
                            ))}
                        </FilterSelect>
                        <FilterSelect label="Filial" value={branchId} onChange={(value) => apply({ branch_id: value })}>
                            <option value="">Todas as filiais</option>
                            {(options.branches ?? []).map((branch) => (
                                <option key={branch.id} value={branch.id}>{branch.name}</option>
                            ))}
                        </FilterSelect>
                        <FilterSelect label="Centro de custo" value={costCenterId} onChange={(value) => apply({ cost_center_id: value })}>
                            <option value="">Todos os centros</option>
                            {(options.cost_centers ?? []).map((center) => (
                                <option key={center.id} value={center.id}>{center.name}</option>
                            ))}
                        </FilterSelect>
                        <div className="text-[11px] font-medium text-gray-500 dark:text-gray-400">
                            Cenário
                            <div className="mt-1 flex rounded-lg bg-gray-100 p-1 dark:bg-gray-800">
                                {[['realizado', 'Realizado'], ['projetado', 'Projetado']].map(([key, label]) => (
                                    <button
                                        key={key}
                                        type="button"
                                        onClick={() => apply({ scenario: key })}
                                        className={`rounded-md px-3 py-1.5 text-sm font-medium ${
                                            scenario === key
                                                ? 'bg-gray-900 text-white shadow-sm dark:bg-gray-100 dark:text-gray-900'
                                                : 'text-gray-500 hover:text-gray-800 dark:text-gray-400'
                                        }`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                    {filters.account_note && (
                        <p className="mb-4 text-xs text-gray-500 dark:text-gray-400">{filters.account_note}</p>
                    )}

                    {!tableMaximized && (
                    <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-7">
                        {KPI_CARDS.map((card) => (
                            <article key={card.key} className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                                <div className="flex items-center gap-2">
                                    <span className={`flex h-7 w-7 items-center justify-center rounded-full ${card.iconClass}`}>
                                        <Icon name={card.icon} className="text-xs" />
                                    </span>
                                    <span className="text-[11px] font-medium text-gray-500 dark:text-gray-400">{card.label}</span>
                                </div>
                                <p className={`mt-2 text-lg font-semibold tracking-tight ${card.valueClass} dark:text-gray-100`}>
                                    {formatMoney(kpis[card.key]?.value)}
                                </p>
                                <Delta delta={kpis[card.key]?.delta} invert={card.invertDelta} />
                                {kpis[card.key]?.hint && !kpis[card.key]?.delta && (
                                    <p className="mt-1 text-[11px] text-gray-400">{kpis[card.key].hint}</p>
                                )}
                            </article>
                        ))}
                        <article className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                            <div className="flex items-center gap-2">
                                <span className="flex h-7 w-7 items-center justify-center rounded-full bg-amber-50 text-amber-600">
                                    <Icon name="calendar-days" className="text-xs" />
                                </span>
                                <span className="text-[11px] font-medium text-gray-500 dark:text-gray-400">Contas previstas</span>
                            </div>
                            <p className="mt-2 text-lg font-semibold text-gray-900 dark:text-gray-100">{kpis.upcoming_count?.value ?? 0}</p>
                            <p className="mt-1 text-[11px] text-gray-400">{kpis.upcoming_count?.hint}</p>
                        </article>
                        <article className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                            <div className="flex items-center gap-2">
                                <span className="flex h-7 w-7 items-center justify-center rounded-full bg-cyan-50 text-cyan-600">
                                    <Icon name="droplet" className="text-xs" />
                                </span>
                                <span className="text-[11px] font-medium text-gray-500 dark:text-gray-400">Nível de liquidez</span>
                            </div>
                            <p className="mt-2 text-lg font-semibold text-gray-900 dark:text-gray-100">{formatRatio(kpis.liquidity?.value)}</p>
                            <p className={`mt-1 text-[11px] font-medium ${healthClass}`}>{kpis.liquidity?.health ?? 'Sem base'}</p>
                        </article>
                    </div>
                    )}

                    <ResizableSplit
                        storageKey="financial-cash-flow"
                        maximized={tableMaximized}
                        onMaximizedChange={setTableMaximized}
                        right={(
                            <div className="space-y-4">
                                <Panel
                                    title="Evolução do saldo diário"
                                    subtitle="Saldo em conta, entradas e saídas no período."
                                >
                                    <DailyBalanceChart daily={dashboard?.daily} />
                                </Panel>
                                <Panel
                                    title="Entradas vs saídas por semana"
                                    subtitle="Comparativo de valores no período."
                                >
                                    <WeeklyFlowChart weekly={dashboard?.weekly} />
                                </Panel>
                                <Panel
                                    title="Projeção de saldo (próximos 30 dias)"
                                    subtitle="Cenário com títulos em aberto. A faixa é uma margem de 10%."
                                >
                                    <ProjectionChart projection={dashboard?.projection} />
                                </Panel>
                                <Panel
                                    title="Próximos eventos de caixa"
                                    subtitle="Contas a receber e a pagar nos próximos dias."
                                    action={(
                                        <button
                                            type="button"
                                            onClick={() => openTab({ route: 'financial.titles.index' })}
                                            className="text-xs font-medium text-sky-600 hover:text-sky-700"
                                        >
                                            Ver todos
                                        </button>
                                    )}
                                >
                                    <ul className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {(dashboard?.upcoming ?? []).length === 0 && (
                                            <li className="py-6 text-center text-sm text-gray-500">Nenhum título em aberto nos próximos 30 dias.</li>
                                        )}
                                        {(dashboard?.upcoming ?? []).map((event) => (
                                            <li key={event.id}>
                                                <button
                                                    type="button"
                                                    onClick={() => openTab({ route: event.route })}
                                                    className="flex w-full items-center gap-3 py-2.5 text-left hover:bg-gray-50 dark:hover:bg-gray-800/60"
                                                >
                                                    <span className={`flex h-10 w-10 shrink-0 flex-col items-center justify-center rounded-full text-[10px] font-semibold ${
                                                        event.direction === 'in'
                                                            ? 'bg-emerald-50 text-emerald-700'
                                                            : 'bg-rose-50 text-rose-700'
                                                    }`}
                                                    >
                                                        <span className="text-sm leading-none">{event.day}</span>
                                                        {event.month}
                                                    </span>
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-sm font-medium text-gray-900 dark:text-gray-100">{event.title}</span>
                                                        <span className="block truncate text-xs text-gray-500">{event.subtitle}</span>
                                                    </span>
                                                    <span className="text-right">
                                                        <span className={`block text-sm font-semibold ${event.direction === 'in' ? 'text-emerald-600' : 'text-rose-600'}`}>
                                                            {formatMoney(event.amount)}
                                                        </span>
                                                        <span className="text-[11px] text-gray-400">{event.action}</span>
                                                    </span>
                                                </button>
                                            </li>
                                        ))}
                                    </ul>
                                </Panel>
                                <Panel
                                    title="Insights executivos"
                                    action={(
                                        <button
                                            type="button"
                                            onClick={() => {
                                                try {
                                                    localStorage.setItem('reportHub.activeTab', 'financeiro');
                                                } catch {
                                                    // ignore
                                                }

                                                router.visit(workspacePathname(route('platform.report-hub.index')));
                                            }}
                                            className="text-xs font-medium text-sky-600 hover:text-sky-700"
                                        >
                                            Ver relatório completo
                                        </button>
                                    )}
                                >
                                    <div className="grid gap-3">
                                        <Insight
                                            icon="triangle-exclamation"
                                            iconClass="bg-rose-50 text-rose-600"
                                            insight={dashboard?.insights?.risk}
                                        />
                                        <Insight
                                            icon="arrow-trend-down"
                                            iconClass="bg-sky-50 text-sky-600"
                                            insight={dashboard?.insights?.largest_outflow}
                                        />
                                        <Insight
                                            icon="trophy"
                                            iconClass="bg-emerald-50 text-emerald-600"
                                            insight={dashboard?.insights?.best_week}
                                        />
                                    </div>
                                </Panel>
                            </div>
                        )}
                        left={(
                    <section className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900" data-tour="tour-table">
                        <div className="flex items-start justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                            <div>
                                <h2 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Movimentações do período</h2>
                                <p className="mt-0.5 text-xs text-gray-500">
                                    {filters.period_label ? `${filters.period_label}. ` : ''}
                                    Baixas e transferências já realizadas.
                                    {dashboard?.movements?.truncated ? ' Mostrando as 80 mais recentes.' : ''}
                                </p>
                            </div>
                            {exportHref && (
                                <a
                                    href={exportHref}
                                    onClick={(event) => openExport(exportHref, event)}
                                    className="inline-flex items-center gap-2 rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                                >
                                    <Icon name="download" className="text-xs" />
                                    Exportar
                                </a>
                            )}
                        </div>
                        <div className="overflow-x-auto">
                            <table className="min-w-full text-sm">
                                <thead>
                                    <tr className="text-left text-[11px] uppercase tracking-wide text-gray-400">
                                        <th className="px-4 py-2 font-medium">Data</th>
                                        <th className="px-4 py-2 font-medium">Descrição</th>
                                        <th className="px-4 py-2 font-medium">Categoria</th>
                                        <th className="px-4 py-2 font-medium">Conta bancária</th>
                                        <th className="px-4 py-2 font-medium">Tipo</th>
                                        <th className="px-4 py-2 text-right font-medium">Valor</th>
                                        <th className="px-4 py-2 text-right font-medium">Saldo acumulado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {movements.length === 0 && (
                                        <tr>
                                            <td colSpan={7} className="px-4 py-10 text-center text-sm text-gray-500">
                                                Nenhuma movimentação realizada neste período.
                                            </td>
                                        </tr>
                                    )}
                                    {movements.map((row) => (
                                        <tr key={row.id} className="border-t border-gray-100 dark:border-gray-800">
                                            <td className="whitespace-nowrap px-4 py-2.5 text-gray-600 dark:text-gray-300">{row.date}</td>
                                            <td className="px-4 py-2.5 font-medium text-gray-900 dark:text-gray-100">{row.description}</td>
                                            <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{row.category}</td>
                                            <td className="px-4 py-2.5 text-gray-600 dark:text-gray-300">{row.account}</td>
                                            <td className="px-4 py-2.5">
                                                <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ${
                                                    row.type === 'in'
                                                        ? 'bg-emerald-50 text-emerald-700'
                                                        : 'bg-rose-50 text-rose-700'
                                                }`}
                                                >
                                                    {row.type_label}
                                                </span>
                                            </td>
                                            <td className={`whitespace-nowrap px-4 py-2.5 text-right font-medium ${row.type === 'in' ? 'text-emerald-600' : 'text-rose-600'}`}>
                                                {formatMoney(row.amount)}
                                            </td>
                                            <td className="whitespace-nowrap px-4 py-2.5 text-right text-gray-700 dark:text-gray-200">
                                                {formatMoney(row.balance)}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                        )}
                    />
                </div>
            </AppShell>

            <CashFlowListAssistant
                month={month}
                scenario={scenario}
                financialAccountId={accountId}
                branchId={branchId}
                costCenterId={costCenterId}
                onApplyDashboardFilters={(patch) => apply(patch)}
            />
        </>
    );
}

function Insight({ icon, iconClass, insight }) {
    if (!insight) {
        return null;
    }

    return (
        <article className="rounded-xl border border-gray-100 bg-gray-50/70 p-3 dark:border-gray-800 dark:bg-gray-800/40">
            <div className="mb-2 flex items-center gap-2">
                <span className={`flex h-7 w-7 items-center justify-center rounded-full ${iconClass}`}>
                    <Icon name={icon} className="text-xs" />
                </span>
                <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{insight.title}</h3>
            </div>
            <p className="text-xs text-gray-500 dark:text-gray-400">{insight.detail}</p>
            <p className="mt-2 text-lg font-semibold text-gray-900 dark:text-gray-100">
                {insight.value == null ? '—' : formatMoney(insight.value)}
            </p>
            <p className="text-[11px] text-gray-400">{insight.hint}</p>
        </article>
    );
}
