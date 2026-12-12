import AgentRunDetailsPanel, { RunStatusBadge } from '@/Components/Automation/AgentRunDetailsPanel';
import { plainTextFromMarkdown } from '@/Components/Construtor/MarkdownContent';
import Icon from '@/Components/Icon';
import TextInput from '@/Components/TextInput';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useCallback, useState } from 'react';

const STATUS_OPTIONS = [
    { value: 'completed', label: 'Concluída' },
    { value: 'failed', label: 'Falhou' },
    { value: 'skipped', label: 'Ignorada' },
    { value: 'running', label: 'Em execução' },
];

function buildAuditParams(filters, overrides = {}) {
    const next = { ...filters, ...overrides };
    const params = {
        audit_from: next.audit_from,
        audit_to: next.audit_to,
    };

    if (next.audit_flow) {
        params.audit_flow = next.audit_flow;
    }
    if (next.audit_agent) {
        params.audit_agent = next.audit_agent;
    }
    if (next.audit_q) {
        params.audit_q = next.audit_q;
    }
    if (next.audit_run) {
        params.audit_run = next.audit_run;
    }
    if (Array.isArray(next.audit_status) && next.audit_status.length > 0) {
        params.audit_status = next.audit_status;
    }
    if (next.audit_page) {
        params.audit_page = next.audit_page;
    }

    return params;
}

export default function AuditWorkspace({ automationAudit, flows = [], agents = [] }) {
    const filters = automationAudit?.filters ?? {};
    const rows = automationAudit?.rows ?? [];
    const pagination = automationAudit?.pagination ?? {};
    const selectedRun = automationAudit?.selected_run ?? null;
    const [localQ, setLocalQ] = useState(filters.audit_q ?? '');
    const [loading, setLoading] = useState(false);

    const reloadAudit = useCallback(
        (overrides = {}) => {
            setLoading(true);
            if (typeof window !== 'undefined') {
                sessionStorage.setItem('automation-agents-workspace-tab', 'audit');
            }

            router.get(route('automation.agents.index'), buildAuditParams(filters, overrides), {
                preserveState: true,
                preserveScroll: true,
                only: ['automationAudit'],
                onFinish: () => setLoading(false),
            });
        },
        [filters],
    );

    const toggleStatus = (value) => {
        const current = Array.isArray(filters.audit_status) ? [...filters.audit_status] : [];
        const next = current.includes(value) ? current.filter((s) => s !== value) : [...current, value];
        reloadAudit({ audit_status: next, audit_page: 1, audit_run: null });
    };

    return (
        <div
            data-tour="automation-audit"
            className="grid h-[calc(100dvh-12rem)] max-h-full min-h-0 min-w-0 gap-6 overflow-hidden sm:h-[calc(100dvh-11rem)] lg:grid-cols-[minmax(300px,380px)_minmax(0,1fr)] lg:grid-rows-[minmax(0,1fr)]"
        >
            <aside className="flex min-h-0 flex-col gap-3 overflow-hidden rounded-2xl border border-gray-200 bg-white/90 p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900/90">
                <div className="shrink-0 space-y-3 border-b border-gray-100 pb-3 dark:border-gray-800">
                    <p className="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        Filtros
                    </p>
                    <div className="grid grid-cols-2 gap-2">
                        <label className="block text-xs text-gray-500 dark:text-gray-400">
                            De
                            <input
                                type="date"
                                className="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-900"
                                value={filters.audit_from ?? ''}
                                onChange={(e) => reloadAudit({ audit_from: e.target.value, audit_page: 1, audit_run: null })}
                            />
                        </label>
                        <label className="block text-xs text-gray-500 dark:text-gray-400">
                            Até
                            <input
                                type="date"
                                className="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-900"
                                value={filters.audit_to ?? ''}
                                onChange={(e) => reloadAudit({ audit_to: e.target.value, audit_page: 1, audit_run: null })}
                            />
                        </label>
                    </div>
                    <select
                        className="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-900"
                        value={filters.audit_flow ?? ''}
                        onChange={(e) => reloadAudit({ audit_flow: e.target.value || null, audit_page: 1, audit_run: null })}
                    >
                        <option value="">Todos os fluxos</option>
                        {flows.map((flow) => (
                            <option key={flow.id} value={flow.id}>
                                {flow.name}
                            </option>
                        ))}
                    </select>
                    <select
                        className="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm dark:border-gray-600 dark:bg-gray-900"
                        value={filters.audit_agent ?? ''}
                        onChange={(e) => reloadAudit({ audit_agent: e.target.value || null, audit_page: 1, audit_run: null })}
                    >
                        <option value="">Todos os cargos</option>
                        {agents.map((agent) => (
                            <option key={agent.id} value={agent.id}>
                                {agent.name}
                            </option>
                        ))}
                    </select>
                    <h3 className="text-xs font-medium text-gray-500">Status</h3>
                    <div className="flex flex-wrap gap-1.5">
                        {STATUS_OPTIONS.map((option) => {
                            const active = (filters.audit_status ?? []).includes(option.value);

                            return (
                                <button
                                    key={option.value}
                                    type="button"
                                    onClick={() => toggleStatus(option.value)}
                                    className={`rounded-full px-2.5 py-0.5 text-xs font-medium ${
                                        active
                                            ? 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200'
                                            : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400'
                                    }`}
                                >
                                    {option.label}
                                </button>
                            );
                        })}
                    </div>
                    <form
                        className="flex gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            reloadAudit({ audit_q: localQ.trim(), audit_page: 1, audit_run: null });
                        }}
                    >
                        <TextInput
                            className="flex-1 text-sm"
                            placeholder="Buscar no resumo ou erro…"
                            value={localQ}
                            onChange={(e) => setLocalQ(e.target.value)}
                        />
                        <button
                            type="submit"
                            className="rounded-lg border border-gray-200 px-3 text-sm font-medium text-gray-700 dark:border-gray-600 dark:text-gray-200"
                        >
                            Buscar
                        </button>
                    </form>
                </div>

                <div className="flex min-h-0 flex-1 flex-col overflow-hidden">
                    {loading ? (
                        <p className="py-8 text-center text-sm text-gray-500">
                            <Icon name="circle-notch" className="mr-2 inline h-4 w-4 animate-spin" />
                            Atualizando…
                        </p>
                    ) : rows.length === 0 ? (
                        <p className="py-8 text-center text-sm text-gray-500 dark:text-gray-400">
                            Nenhum evento no período.
                        </p>
                    ) : (
                        <ul className="min-h-0 flex-1 space-y-1 overflow-y-auto overscroll-contain pr-0.5">
                            {rows.map((row) => {
                                const active = selectedRun?.id === row.id;

                                return (
                                    <li key={row.id}>
                                        <button
                                            type="button"
                                            onClick={() => reloadAudit({ audit_run: row.id })}
                                            className={`w-full rounded-xl px-3 py-2.5 text-left transition ${
                                                active
                                                    ? 'bg-indigo-50 ring-1 ring-indigo-200 dark:bg-indigo-950/40 dark:ring-indigo-800'
                                                    : 'hover:bg-gray-50 dark:hover:bg-gray-800/60'
                                            }`}
                                        >
                                            <div className="flex flex-wrap items-center gap-2">
                                                <RunStatusBadge status={row.status} label={row.status_label} />
                                                <span className="text-[11px] text-gray-500 dark:text-gray-400">
                                                    {formatDateTime(row.started_at ?? row.created_at)}
                                                </span>
                                            </div>
                                            <p className="mt-1 truncate text-sm font-medium text-gray-900 dark:text-white">
                                                {row.automation_name ?? 'Fluxo'}
                                            </p>
                                            <p className="truncate text-xs text-gray-600 dark:text-gray-400">
                                                {row.subject_link?.label
                                                    ?? (row.summary ? plainTextFromMarkdown(row.summary) : '')}
                                            </p>
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    )}

                    {pagination.last_page > 1 ? (
                        <div className="mt-2 flex shrink-0 items-center justify-between border-t border-gray-100 pt-2 text-xs dark:border-gray-800">
                            <span className="text-gray-500">
                                Pág. {pagination.current_page} / {pagination.last_page}
                            </span>
                            <div className="flex gap-1">
                                <button
                                    type="button"
                                    disabled={pagination.current_page <= 1}
                                    onClick={() => reloadAudit({ audit_page: pagination.current_page - 1 })}
                                    className="rounded border border-gray-200 px-2 py-1 disabled:opacity-40 dark:border-gray-600"
                                >
                                    Anterior
                                </button>
                                <button
                                    type="button"
                                    disabled={pagination.current_page >= pagination.last_page}
                                    onClick={() => reloadAudit({ audit_page: pagination.current_page + 1 })}
                                    className="rounded border border-gray-200 px-2 py-1 disabled:opacity-40 dark:border-gray-600"
                                >
                                    Próxima
                                </button>
                            </div>
                        </div>
                    ) : null}
                </div>
            </aside>

            <section className="flex min-h-0 min-w-0 flex-col overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
                <div className="mb-3 shrink-0 border-b border-gray-100 pb-2 dark:border-gray-800">
                    <h2 className="text-sm font-semibold text-gray-900 dark:text-white">Detalhe do evento</h2>
                    <p className="text-xs text-gray-500 dark:text-gray-400">
                        Passos, motivo de ignorado, registro e subfluxos.
                    </p>
                </div>
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain pr-1">
                    <AgentRunDetailsPanel run={selectedRun} />
                </div>
            </section>
        </div>
    );
}