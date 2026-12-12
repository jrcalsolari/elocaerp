import Icon from '@/Components/Icon';
import JsonTreeView from '@/Components/Integrations/Inbound/JsonTreeView';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const ENTITY = 'inbound_webhook_delivery';
const ONLY = ['deliveries', 'delivery'];
const ACTION_LABELS = { created: 'criado', updated: 'atualizado' };

function formatTime(iso) {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit', second: '2-digit' }).format(new Date(iso));
}

/**
 * Log de eventos recebidos ao vivo: filtro por situação, detalhe (payload, headers, ações, erros) e reprocessar.
 * Carrega por reload parcial do Inertia sem alterar a URL.
 */
export default function DeliveryTimeline({ webhookId, deliveries, delivery }) {
    const [status, setStatus] = useState(null);
    const [selectedId, setSelectedId] = useState(null);
    const [loading, setLoading] = useState(false);
    const [detailTab, setDetailTab] = useState('result');
    const pending = useRef(null);
    const statusCatalog = useStatusCatalog(ENTITY);

    const load = useCallback((next = {}) => {
        const params = {
            inbound_webhook: webhookId,
            inbound_status: next.status !== undefined ? next.status : status,
            inbound_delivery: next.delivery !== undefined ? next.delivery : selectedId,
        };
        setLoading(true);
        router.reload({
            only: ONLY,
            data: Object.fromEntries(Object.entries(params).filter(([, value]) => value)),
            preserveUrl: true,
            preserveState: true,
            preserveScroll: true,
            onFinish: () => setLoading(false),
        });
    }, [webhookId, status, selectedId]);

    useEffect(() => {
        if (webhookId) {
            load();
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [webhookId]);

    useTenantChannel(webhookId ? `inbound-webhooks.${webhookId}` : null, '.inbound-webhook.delivery.updated', () => {
        clearTimeout(pending.current);
        pending.current = setTimeout(() => load(), 400);
    });

    useEffect(() => () => clearTimeout(pending.current), []);

    const items = deliveries?.webhook_id === webhookId ? deliveries.items ?? [] : [];
    const counts = deliveries?.webhook_id === webhookId ? deliveries.counts ?? {} : {};
    const total = Object.values(counts).reduce((sum, value) => sum + value, 0);
    const detail = delivery && delivery.id === selectedId ? delivery : null;

    const select = (id) => {
        setSelectedId(id);
        setDetailTab('result');
        load({ delivery: id });
    };

    const filter = (value) => {
        setStatus(value);
        load({ status: value });
    };

    const reprocess = (id) => {
        router.post(route('platform.inbound-webhooks.deliveries.reprocess', id), {}, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => load(),
        });
    };

    return (
        <div className="grid min-h-0 flex-1 gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]">
            <section className="flex min-h-[420px] flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950">
                <header className="flex flex-wrap items-center gap-1.5 border-b border-gray-100 p-3 dark:border-gray-800">
                    <FilterChip active={status === null} onClick={() => filter(null)} label="Todos" count={total} />
                    {(statusCatalog.options ?? []).filter((option) => counts[option.value]).map((option) => (
                        <FilterChip key={option.value} active={status === option.value} onClick={() => filter(option.value)} label={option.label} count={counts[option.value]} />
                    ))}
                    <span className="ml-auto inline-flex items-center gap-1.5 text-[11px] text-emerald-600">
                        <span className="relative flex h-2 w-2">
                            <span className="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-60" />
                            <span className="relative inline-flex h-2 w-2 rounded-full bg-emerald-500" />
                        </span>
                        ao vivo
                    </span>
                </header>

                <ul className={`min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto dark:divide-gray-800 ${loading && items.length === 0 ? 'animate-pulse' : ''}`}>
                    {items.length === 0 && (
                        <li className="flex flex-col items-center justify-center px-6 py-16 text-center">
                            <Icon name="inbox" className="text-3xl text-gray-300 dark:text-gray-700" />
                            <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">{loading ? 'Carregando eventos…' : 'Nenhum evento ainda'}</p>
                            {!loading && <p className="mt-1 text-xs text-gray-500">Eventos enviados para a URL aparecem aqui na hora.</p>}
                        </li>
                    )}
                    {items.map((item) => (
                        <li key={item.id}>
                            <button
                                type="button"
                                onClick={() => select(item.id)}
                                className={`flex w-full items-start gap-3 px-3 py-2.5 text-left transition hover:bg-gray-50 dark:hover:bg-gray-900 ${selectedId === item.id ? 'bg-indigo-50/70 dark:bg-indigo-950/30' : ''}`}
                            >
                                <div className="min-w-0 flex-1">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        <StatusBadge value={item.status} entityType={ENTITY} />
                                        {item.is_test && <span className="rounded bg-violet-100 px-1.5 text-[10px] font-medium text-violet-700 dark:bg-violet-950 dark:text-violet-200">teste</span>}
                                        {item.replay_of_id && <span className="rounded bg-sky-100 px-1.5 text-[10px] font-medium text-sky-700 dark:bg-sky-950 dark:text-sky-200">reprocessado</span>}
                                        {Object.entries(item.actions ?? {}).map(([action, count]) => (
                                            <span key={action} className="text-[11px] text-gray-500">{count} {ACTION_LABELS[action] ?? action}</span>
                                        ))}
                                    </div>
                                    {(item.actions_run ?? []).length > 1 && (
                                        <p className="mt-1 flex flex-wrap gap-1">
                                            {item.actions_run.map((run, index) => (
                                                <span key={index} className={`rounded px-1.5 text-[10px] ${run.rolled_back ? 'bg-gray-100 text-gray-500 line-through' : run.status === 'succeeded' ? 'bg-emerald-50 text-emerald-700' : run.status === 'failed' ? 'bg-rose-50 text-rose-700' : 'bg-gray-100 text-gray-500'}`} title={run.rolled_back ? 'Desfeita: outra ação do evento falhou' : run.message}>
                                                    {run.name}
                                                </span>
                                            ))}
                                        </p>
                                    )}
                                    {item.error_message && <p className="mt-1 line-clamp-2 text-xs text-rose-600">{item.error_message}</p>}
                                    <p className="mt-1 text-[11px] text-gray-400">
                                        {item.external_id ? <>ID externo <code className="font-mono">{item.external_id}</code> · </> : null}
                                        {(item.payload_bytes / 1024).toFixed(1)} KB
                                        {item.duration_ms != null ? ` · ${item.duration_ms} ms` : ''}
                                        {item.attempts > 1 ? ` · ${item.attempts} tentativas` : ''}
                                    </p>
                                </div>
                                <time className="shrink-0 text-[11px] text-gray-400">{formatTime(item.created_at)}</time>
                            </button>
                        </li>
                    ))}
                </ul>
            </section>

            <section className="flex min-h-[420px] flex-col rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950">
                {!selectedId ? (
                    <div className="flex flex-1 flex-col items-center justify-center px-6 text-center">
                        <Icon name="hand-pointer" className="text-3xl text-indigo-200 dark:text-indigo-800" />
                        <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">Escolha um evento</p>
                        <p className="mt-1 text-xs text-gray-500">Veja o que chegou, o que cada ação fez e reprocesse se precisar.</p>
                    </div>
                ) : !detail ? (
                    <div className="flex-1 animate-pulse space-y-3 p-4">
                        <div className="h-5 w-1/3 rounded bg-gray-100 dark:bg-gray-800" />
                        <div className="h-24 rounded bg-gray-100 dark:bg-gray-800" />
                        <div className="h-40 rounded bg-gray-100 dark:bg-gray-800" />
                    </div>
                ) : (
                    <>
                        <header className="flex flex-wrap items-center gap-2 border-b border-gray-100 p-3 dark:border-gray-800">
                            <StatusBadge value={detail.status} entityType={ENTITY} />
                            <span className="text-xs text-gray-500">{formatTime(detail.created_at)}</span>
                            {detail.source_ip && <span className="text-xs text-gray-400">· {detail.source_ip}</span>}
                            <span className={`text-xs ${detail.signature_valid ? 'text-emerald-600' : 'text-gray-400'}`}>
                                <Icon name={detail.signature_valid ? 'shield-halved' : 'flask'} className="mr-1" />
                                {detail.signature_valid ? 'assinatura válida' : 'sem assinatura (teste)'}
                            </span>
                            {detail.is_final && detail.status !== 'captured' && (
                                <button
                                    type="button"
                                    onClick={() => reprocess(detail.id)}
                                    className="ml-auto inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-500"
                                >
                                    <Icon name="rotate-right" />
                                    Reprocessar
                                </button>
                            )}
                        </header>
                        <nav className="flex gap-1 border-b border-gray-100 px-3 pt-2 dark:border-gray-800">
                            {[['result', 'Resultado'], ['payload', 'Payload'], ['headers', 'Headers']].map(([id, label]) => (
                                <button
                                    key={id}
                                    type="button"
                                    onClick={() => setDetailTab(id)}
                                    className={`border-b-2 px-3 pb-2 text-xs font-medium transition ${detailTab === id ? 'border-indigo-500 text-indigo-700 dark:text-indigo-300' : 'border-transparent text-gray-500 hover:text-gray-800'}`}
                                >
                                    {label}
                                </button>
                            ))}
                        </nav>
                        <div className="min-h-0 flex-1 overflow-y-auto p-3">
                            {detailTab === 'result' && <ResultPanel detail={detail} />}
                            {detailTab === 'payload' && (detail.payload ? <JsonTreeView payload={detail.payload} mappedPaths={new Set()} /> : <p className="text-xs text-gray-500">Payload não armazenado (evento rejeitado).</p>)}
                            {detailTab === 'headers' && (
                                <dl className="space-y-1 text-xs">
                                    {Object.entries(detail.headers ?? {}).map(([key, value]) => (
                                        <div key={key} className="flex gap-3">
                                            <dt className="w-48 shrink-0 font-mono text-gray-400">{key}</dt>
                                            <dd className="min-w-0 break-all font-mono text-gray-700 dark:text-gray-200">{[].concat(value).join(', ')}</dd>
                                        </div>
                                    ))}
                                </dl>
                            )}
                        </div>
                    </>
                )}
            </section>
        </div>
    );
}

function ResultPanel({ detail }) {
    const { openTab } = useWorkspaceTabs();
    const records = detail.result?.records ?? [];
    const actions = detail.result?.actions ?? [];
    const errors = Object.entries(detail.errors ?? {});

    return (
        <div className="space-y-4">
            {detail.error_message && (
                <p className="rounded-xl bg-rose-50 px-3 py-2 text-sm text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">{detail.error_message}</p>
            )}

            {records.length > 0 && (
                <div>
                    <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Registros gravados</p>
                    <ul className="space-y-1.5">
                        {records.map((record) => (
                            <li key={`${record.target_key}-${record.internal_id}`} className="flex items-center gap-2 rounded-xl border border-emerald-100 bg-emerald-50/60 px-3 py-2 text-sm dark:border-emerald-900 dark:bg-emerald-950/20">
                                <Icon name={record.action === 'created' ? 'circle-plus' : 'pen-to-square'} className="text-emerald-600" />
                                <span className="text-gray-500">{record.target_label}</span>
                                <span className="min-w-0 flex-1 truncate font-medium text-gray-900 dark:text-white">{record.label}</span>
                                <span className="text-[11px] text-emerald-700 dark:text-emerald-300">{ACTION_LABELS[record.action] ?? record.action}</span>
                                {record.index_route && route().has(record.index_route) && (
                                    <button type="button" onClick={() => openTab({ route: record.index_route })} className="text-xs font-medium text-indigo-600 hover:underline">
                                        Abrir lista
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {actions.length > 0 && (
                <div>
                    <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Ações do evento</p>
                    <ol className="space-y-1.5">
                        {actions.map((action, index) => (
                            <li key={`${action.key}-${index}`} className="flex items-start gap-2 rounded-xl border border-gray-100 px-3 py-2 text-xs dark:border-gray-800">
                                <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-violet-100 text-[10px] font-bold text-violet-700 dark:bg-violet-950 dark:text-violet-200">{index + 1}</span>
                                <div className="min-w-0 flex-1">
                                    <p className="font-medium text-gray-800 dark:text-gray-100">{action.name}</p>
                                    <p className="text-gray-500">{action.message}</p>
                                </div>
                                {action.rolled_back ? (
                                    <span className="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">Desfeita</span>
                                ) : (
                                    <StatusBadge value={action.status} entityType={ENTITY} />
                                )}
                            </li>
                        ))}
                    </ol>
                </div>
            )}

            {errors.length > 0 && (
                <div>
                    <p className="mb-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-400">Erros por campo</p>
                    <ul className="space-y-1">
                        {errors.map(([field, messages]) => (
                            <li key={field} className="flex gap-2 rounded-lg bg-rose-50 px-3 py-1.5 text-xs text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">
                                <code className="shrink-0 font-mono font-semibold">{field}</code>
                                {[].concat(messages).join(' ')}
                            </li>
                        ))}
                    </ul>
                </div>
            )}

            {records.length === 0 && actions.length === 0 && errors.length === 0 && !detail.error_message && (
                <p className="text-xs text-gray-500">{detail.is_final ? 'Sem registros gravados.' : 'Processando…'}</p>
            )}
        </div>
    );
}

function FilterChip({ active, onClick, label, count }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium transition ${
                active ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300'
            }`}
        >
            {label}
            {count != null && <span className={`rounded-full px-1.5 text-[10px] ${active ? 'bg-white/20' : 'bg-white dark:bg-gray-900'}`}>{count}</span>}
        </button>
    );
}
