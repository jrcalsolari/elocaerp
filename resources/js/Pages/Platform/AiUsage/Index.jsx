import CockpitChartPanel from '@/Components/Cockpit/CockpitChartPanel';
import Modal from '@/Components/Modal';
import PaginationNav from '@/Components/PaginationNav';
import AppShell from '@/Layouts/AppShell';
import AiUsageDetail from '@/Pages/Platform/AiUsage/Partials/AiUsageDetail';
import AiPricingPanel from '@/Pages/Platform/AiUsage/Partials/AiPricingPanel';
import { formatBrl, formatTokens, formatUsd } from '@/Pages/Platform/AiUsage/aiUsageFormat';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const STATUS_LABELS = { ok: 'Concluída', pending_approval: 'Aguardando confirmação', error: 'Erro' };

function variation(current, previous) {
    const now = Number(current ?? 0);
    const before = Number(previous ?? 0);

    if (before === 0) {
        return null;
    }

    return Math.round(((now - before) / before) * 1000) / 10;
}

function Kpi({ label, value, hint, delta }) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{label}</p>
            <p className="mt-1 text-2xl font-semibold tabular-nums text-gray-900 dark:text-gray-100">{value}</p>
            <div className="mt-1 flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                {hint ? <span>{hint}</span> : null}
                {delta != null ? (
                    <span className={delta > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'}>
                        {delta > 0 ? '+' : ''}
                        {delta}% vs período anterior
                    </span>
                ) : null}
            </div>
        </div>
    );
}

function RankingTable({ title, rows, labelHeader }) {
    return (
        <div className="rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
            <h3 className="border-b border-gray-200 px-4 py-2 text-sm font-semibold dark:border-gray-700">{title}</h3>
            {rows.length === 0 ? (
                <p className="p-4 text-sm text-gray-500">Sem uso no período.</p>
            ) : (
                <table className="min-w-full text-sm">
                    <thead className="text-xs text-gray-500 dark:text-gray-400">
                        <tr>
                            <th className="px-4 py-2 text-left">{labelHeader}</th>
                            <th className="px-4 py-2 text-right">Chamadas</th>
                            <th className="px-4 py-2 text-right">Tokens</th>
                            <th className="px-4 py-2 text-right">USD</th>
                            <th className="px-4 py-2 text-right">BRL</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {rows.map((row) => (
                            <tr key={row.key ?? row.label}>
                                <td className="px-4 py-1.5">{row.label}</td>
                                <td className="px-4 py-1.5 text-right tabular-nums">{formatTokens(row.calls)}</td>
                                <td className="px-4 py-1.5 text-right tabular-nums">{formatTokens(row.total_tokens)}</td>
                                <td className="px-4 py-1.5 text-right tabular-nums">{formatUsd(row.cost_usd)}</td>
                                <td className="px-4 py-1.5 text-right tabular-nums">{formatBrl(row.cost_brl)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}

function FilterSelect({ label, name, value, options, onChange, emptyLabel = 'Todos' }) {
    return (
        <label className="text-xs font-medium text-gray-600 dark:text-gray-300">
            {label}
            <select
                value={value ?? ''}
                onChange={(event) => onChange(name, event.target.value)}
                className="mt-1 block w-48 rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
            >
                {emptyLabel !== null ? <option value="">{emptyLabel}</option> : null}
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

export default function Index({ filters = {}, dashboard = {}, events = {}, options = {}, pricings = [], selectedEvent = null }) {
    const [tab, setTab] = useState('usage');
    const [detailOpen, setDetailOpen] = useState(false);
    const [loadingDetail, setLoadingDetail] = useState(false);
    const totals = dashboard.totals ?? {};
    const previous = dashboard.previous ?? {};

    const applyFilter = (name, value) => {
        router.get(route('platform.ai-usage.index'), { ...filters, [name]: value || undefined }, { preserveState: true, preserveScroll: true });
    };

    const openDetail = (eventId) => {
        setDetailOpen(true);
        setLoadingDetail(true);
        router.post(route('platform.ai-usage.detail'), { ...filters, event: eventId }, {
            only: ['selectedEvent'],
            preserveUrl: true,
            preserveState: true,
            preserveScroll: true,
            onFinish: () => setLoadingDetail(false),
        });
    };

    const charts = useMemo(() => {
        const daily = dashboard.daily ?? [];
        const categories = daily.map((day) => day.date.slice(8, 10) + '/' + day.date.slice(5, 7));

        return [
            {
                id: 'ai_cost_daily',
                type: 'column',
                title: 'Custo por dia (US$)',
                categories,
                valuePrefix: 'US$ ',
                valueDecimals: 4,
                colSpan: 2,
                series: [{ name: 'Custo', data: daily.map((day) => Number(day.cost_usd)) }],
            },
            {
                id: 'ai_cost_by_source',
                type: 'donut',
                title: 'Custo por origem',
                valuePrefix: 'US$ ',
                series: [{ name: 'Custo', data: (dashboard.by_source ?? []).map((row) => ({ name: row.label, y: Number(row.cost_usd) })) }],
            },
            {
                id: 'ai_tokens_daily',
                type: 'areaspline',
                title: 'Tokens por dia',
                categories,
                valuePrefix: '',
                valueDecimals: 0,
                colSpan: 2,
                series: [{ name: 'Tokens', data: daily.map((day) => day.total_tokens) }],
            },
            {
                id: 'ai_cost_by_model',
                type: 'donut',
                title: 'Custo por modelo',
                valuePrefix: 'US$ ',
                series: [{ name: 'Custo', data: (dashboard.by_model ?? []).map((row) => ({ name: row.label, y: Number(row.cost_usd) })) }],
            },
        ];
    }, [dashboard]);

    const cacheShare = Number(totals.input_tokens ?? 0) + Number(totals.cached_input_tokens ?? 0) > 0
        ? Math.round((Number(totals.cached_input_tokens) / (Number(totals.input_tokens) + Number(totals.cached_input_tokens))) * 1000) / 10
        : 0;

    return (
        <AppShell header="Uso de IA da plataforma">
            <Head title="Uso de IA" />
            <div className="space-y-4 p-4">
                <div className="flex flex-wrap items-center gap-2 border-b border-gray-200 dark:border-gray-700">
                    {[
                        ['usage', 'Consumo'],
                        ['pricing', 'Tabela de preços'],
                    ].map(([key, label]) => (
                        <button
                            key={key}
                            type="button"
                            onClick={() => setTab(key)}
                            className={`-mb-px border-b-2 px-3 py-2 text-sm font-medium ${tab === key ? 'border-indigo-600 text-indigo-600 dark:text-indigo-400' : 'border-transparent text-gray-500'}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {tab === 'pricing' ? (
                    <AiPricingPanel pricings={pricings} operations={options.operations ?? []} />
                ) : (
                    <>
                        <div className="flex flex-wrap items-end gap-3">
                            <FilterSelect label="Período" name="period" value={filters.period} options={options.periods ?? []} onChange={applyFilter} emptyLabel={null} />
                            <FilterSelect label="Empresa" name="tenant_id" value={filters.tenant_id} options={options.tenants ?? []} onChange={applyFilter} emptyLabel="Todas" />
                            <FilterSelect label="Origem" name="source" value={filters.source} options={options.sources ?? []} onChange={applyFilter} emptyLabel="Todas" />
                            <FilterSelect label="Modelo" name="model" value={filters.model} options={(options.models ?? []).map((model) => ({ value: model, label: model }))} onChange={applyFilter} />
                            <FilterSelect label="Situação" name="status" value={filters.status} options={options.statuses ?? []} onChange={applyFilter} emptyLabel="Todas" />
                        </div>

                        {(dashboard.pricing_missing ?? []).length > 0 ? (
                            <div className="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200">
                                Modelos sem preço cadastrado (custo não calculado):{' '}
                                {dashboard.pricing_missing.map((row) => `${row.provider}/${row.model} (${row.calls})`).join(', ')}. Cadastre o preço na aba
                                “Tabela de preços” e rode <code>ai-usage:reprice</code>.
                            </div>
                        ) : null}

                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                            <Kpi label="Custo (US$)" value={formatUsd(totals.cost_usd)} delta={variation(totals.cost_usd, previous.cost_usd)} />
                            <Kpi label="Custo (R$)" value={formatBrl(totals.cost_brl)} hint="pela PTAX do dia de cada chamada" />
                            <Kpi label="Tokens" value={formatTokens(totals.total_tokens)} delta={variation(totals.total_tokens, previous.total_tokens)} />
                            <Kpi
                                label="Chamadas"
                                value={formatTokens(totals.calls)}
                                hint={totals.calls ? `média ${formatUsd(Number(totals.cost_usd) / totals.calls)}` : null}
                            />
                            <Kpi label="Cache / erros" value={`${cacheShare}%`} hint={`${formatTokens(totals.errors)} erro(s)`} />
                        </div>

                        <div className="grid gap-4 lg:grid-cols-3">
                            {charts.map((chart) => (
                                <div key={chart.id} className={chart.colSpan === 2 ? 'lg:col-span-2' : ''}>
                                    <CockpitChartPanel chart={chart} />
                                </div>
                            ))}
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            {(dashboard.by_tenant ?? []).length > 0 ? <RankingTable title="Por empresa" rows={dashboard.by_tenant} labelHeader="Empresa" /> : null}
                            <RankingTable title="Por origem" rows={dashboard.by_source ?? []} labelHeader="Origem" />
                            <RankingTable title="Por tela / assistente" rows={dashboard.by_screen ?? []} labelHeader="Tela" />
                            <RankingTable title="Por usuário" rows={dashboard.by_user ?? []} labelHeader="Usuário" />
                        </div>

                        <div className="overflow-x-auto rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                            <h3 className="border-b border-gray-200 px-4 py-2 text-sm font-semibold dark:border-gray-700">Chamadas</h3>
                            <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                                <thead className="bg-gray-50 text-xs text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                    <tr>
                                        <th className="px-3 py-2 text-left">Quando</th>
                                        <th className="px-3 py-2 text-left">Empresa / usuário</th>
                                        <th className="px-3 py-2 text-left">Origem</th>
                                        <th className="px-3 py-2 text-left">Agente / modelo</th>
                                        <th className="px-3 py-2 text-right">Entrada</th>
                                        <th className="px-3 py-2 text-right">Cache</th>
                                        <th className="px-3 py-2 text-right">Saída</th>
                                        <th className="px-3 py-2 text-right">US$</th>
                                        <th className="px-3 py-2 text-right">R$</th>
                                        <th className="px-3 py-2 text-left">Situação</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                    {(events.data ?? []).map((event) => (
                                        <tr
                                            key={event.id}
                                            onClick={() => openDetail(event.id)}
                                            className="cursor-pointer hover:bg-indigo-50/60 dark:hover:bg-gray-800"
                                        >
                                            <td className="whitespace-nowrap px-3 py-2">{formatDateTime(event.created_at)}</td>
                                            <td className="px-3 py-2">
                                                <div>{event.tenant_name}</div>
                                                <div className="text-xs text-gray-500">{event.user_name}</div>
                                            </td>
                                            <td className="px-3 py-2">
                                                <div>{event.source_label}</div>
                                                <div className="text-xs text-gray-500">{event.screen_key ?? event.route_name ?? '—'}</div>
                                            </td>
                                            <td className="px-3 py-2">
                                                <div>
                                                    {event.agent}
                                                    {event.has_children ? <span className="ml-1 text-xs text-indigo-500">+ subagentes</span> : null}
                                                </div>
                                                <div className="text-xs text-gray-500">{event.provider}/{event.model}</div>
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatTokens(event.input_tokens)}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatTokens(event.cached_input_tokens)}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatTokens(event.output_tokens)}</td>
                                            <td className="px-3 py-2 text-right tabular-nums">
                                                {event.pricing_missing ? <span className="text-amber-600">sem preço</span> : formatUsd(event.cost_usd)}
                                            </td>
                                            <td className="px-3 py-2 text-right tabular-nums">{formatBrl(event.cost_brl)}</td>
                                            <td className="px-3 py-2">
                                                <span className={event.status === 'error' ? 'text-rose-600' : ''}>{STATUS_LABELS[event.status] ?? event.status}</span>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            {(events.data ?? []).length === 0 ? <p className="p-6 text-center text-sm text-gray-500">Nenhuma chamada de IA no período.</p> : null}
                            {(events.last_page ?? 1) > 1 ? (
                                <div className="flex justify-end p-3">
                                    <PaginationNav
                                        links={events.links ?? []}
                                        onPageChange={(page) => router.get(route('platform.ai-usage.index'), { ...filters, page }, { preserveState: true, preserveScroll: true })}
                                    />
                                </div>
                            ) : null}
                        </div>
                    </>
                )}
            </div>

            <Modal show={detailOpen} maxWidth="5xl" onClose={() => setDetailOpen(false)} usePortal>
                <AiUsageDetail event={loadingDetail ? null : selectedEvent} loading={loadingDetail} onClose={() => setDetailOpen(false)} onOpenEvent={openDetail} />
            </Modal>
        </AppShell>
    );
}
