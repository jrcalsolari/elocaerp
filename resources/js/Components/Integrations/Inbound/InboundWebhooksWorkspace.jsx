import { useConfirm } from '@/Components/ConfirmDialog';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import Icon from '@/Components/Icon';
import InboundWebhookCreateModal from '@/Components/Integrations/Inbound/InboundWebhookCreateModal';
import InboundWebhookEditor from '@/Components/Integrations/Inbound/InboundWebhookEditor';
import StatusBadge from '@/Components/StatusBadge';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

function relativeTime(iso) {
    if (!iso) {
        return 'nunca';
    }
    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
    const formatter = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });
    if (seconds < 60) {
        return 'agora';
    }
    if (seconds < 3600) {
        return formatter.format(-Math.round(seconds / 60), 'minute');
    }
    if (seconds < 86400) {
        return formatter.format(-Math.round(seconds / 3600), 'hour');
    }

    return formatter.format(-Math.round(seconds / 86400), 'day');
}

/**
 * Plataforma › Webhooks de entrada: lista com saúde das últimas 24h, ativar/pausar, copiar URL,
 * criação enxuta e editor completo.
 */
export default function InboundWebhooksWorkspace({ webhooks, catalog: catalogProp, deliveries, delivery, showCreate, onShowCreateChange }) {
    const { flash } = usePage().props;
    const confirm = useConfirm();
    const [editing, setEditing] = useState(null);
    const lastList = useRef(webhooks ?? null);
    const lastCatalog = useRef(catalogProp ?? null);
    const reloadTimer = useRef(null);

    /* Props adiadas ficam vazias durante a recarga após salvar; manter a última versão evita desmontar o editor. */
    if (webhooks) {
        lastList.current = webhooks;
    }
    if (catalogProp) {
        lastCatalog.current = catalogProp;
    }
    const list = webhooks ?? lastList.current;
    const catalog = catalogProp ?? lastCatalog.current;

    useEffect(() => {
        if (flash?.inbound_webhook_id) {
            setEditing({ id: flash.inbound_webhook_id, tab: flash?.inbound_webhook_secret?.id === flash.inbound_webhook_id ? 'endpoint' : null });
        }
    }, [flash?.inbound_webhook_id, flash?.inbound_webhook_secret]);

    useTenantChannel('inbound-webhooks', '.inbound-webhook.delivery.updated', () => {
        clearTimeout(reloadTimer.current);
        reloadTimer.current = setTimeout(() => router.reload({ only: ['webhooks'], preserveUrl: true }), 1200);
    });

    useEffect(() => () => clearTimeout(reloadTimer.current), []);

    const editingWebhook = editing ? list?.find((webhook) => webhook.id === editing.id) : null;

    const toggle = (webhook, active) => {
        router.post(route('platform.inbound-webhooks.toggle', webhook.id), { active }, { preserveScroll: true, preserveState: true, only: ['webhooks', 'flash'] });
    };

    const destroy = async (webhook) => {
        const accepted = await confirm({
            title: `Excluir “${webhook.name}”?`,
            message: 'A URL para de funcionar na hora. Os registros já criados no ERP continuam, mas o histórico de eventos deste webhook será apagado.',
            confirmLabel: 'Excluir webhook',
        });
        if (accepted) {
            router.delete(route('platform.inbound-webhooks.destroy', webhook.id), { preserveScroll: true, preserveState: true });
        }
    };

    if (!list || !catalog) {
        return (
            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {[0, 1, 2].map((index) => (
                    <div key={index} className="h-48 animate-pulse rounded-2xl border border-gray-200 bg-gray-50 dark:border-gray-800 dark:bg-gray-900" />
                ))}
            </div>
        );
    }

    return (
        <>
            {list.length === 0 ? (
                <EmptyState onCreate={() => onShowCreateChange(true)} />
            ) : (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {list.map((webhook) => (
                        <WebhookCard
                            key={webhook.id}
                            webhook={webhook}
                            onOpen={(tab = null) => setEditing({ id: webhook.id, tab })}
                            onToggle={(active) => toggle(webhook, active)}
                            onDelete={() => destroy(webhook)}
                        />
                    ))}
                </div>
            )}

            {showCreate && (
                <InboundWebhookCreateModal catalog={catalog} onClose={() => onShowCreateChange(false)} onCreated={() => onShowCreateChange(false)} />
            )}

            {editingWebhook && (
                <InboundWebhookEditor
                    key={editingWebhook.id}
                    webhook={editingWebhook}
                    catalog={catalog}
                    deliveries={deliveries}
                    delivery={delivery}
                    initialTab={editing.tab ?? (editingWebhook.mapping?.fields?.length ? 'events' : 'mapping')}
                    onClose={() => setEditing(null)}
                />
            )}
        </>
    );
}

function WebhookCard({ webhook, onOpen, onToggle, onDelete }) {
    const [copied, setCopied] = useState(false);
    const { total, succeeded, failed } = webhook.stats ?? {};
    const rate = total > 0 ? Math.round((succeeded / total) * 100) : null;
    const warnings = (webhook.mapping_issues ?? []).filter((issue) => issue.level !== 'info');
    const routes = (webhook.routes ?? []).filter((route) => route.enabled !== false);
    const active = webhook.status === 'active';

    const copy = async (event) => {
        event.stopPropagation();
        await navigator.clipboard.writeText(webhook.receive_url);
        setCopied(true);
        setTimeout(() => setCopied(false), 1500);
    };

    return (
        <article className={`group flex flex-col rounded-2xl border bg-white shadow-sm transition hover:shadow-md dark:bg-gray-950 ${active ? 'border-gray-200 dark:border-gray-800' : 'border-dashed border-gray-300 dark:border-gray-700'}`}>
            <button type="button" onClick={() => onOpen()} className="flex items-start gap-3 p-4 text-left">
                <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${active ? 'bg-gradient-to-br from-indigo-500 to-violet-500 text-white shadow-sm' : 'bg-gray-100 text-gray-400 dark:bg-gray-800'}`}>
                    <Icon name={webhook.target_icon ?? 'tower-broadcast'} />
                </span>
                <span className="min-w-0 flex-1">
                    <span className="flex items-center gap-2">
                        <span className="truncate text-sm font-semibold text-gray-900 group-hover:text-indigo-700 dark:text-white">{webhook.name}</span>
                        <StatusBadge value={webhook.status} entityType="inbound_webhook" />
                    </span>
                    <span className="mt-0.5 block truncate text-xs text-gray-500 dark:text-gray-400">
                        {webhook.source_system} → {webhook.principal_mode === 'never' ? 'só ações condicionais' : webhook.target_label}
                    </span>
                    {routes.length > 0 && (
                        <span className="mt-1.5 flex flex-wrap gap-1">
                            {routes.slice(0, 4).map((route) => (
                                <span key={route.key} className="inline-flex items-center gap-1 rounded-md bg-violet-50 px-1.5 py-0.5 text-[10px] font-medium text-violet-700 dark:bg-violet-950/40 dark:text-violet-200">
                                    <Icon name={route.target_icon ?? 'code-branch'} />
                                    {route.name}
                                </span>
                            ))}
                            {routes.length > 4 && <span className="text-[10px] text-gray-400">+{routes.length - 4}</span>}
                        </span>
                    )}
                </span>
                {webhook.listening_until && (
                    <span className="inline-flex items-center gap-1 rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-medium text-rose-700 dark:bg-rose-950/40 dark:text-rose-200">
                        <span className="h-1.5 w-1.5 animate-pulse rounded-full bg-rose-500" />
                        capturando
                    </span>
                )}
            </button>

            <div className="mx-4 grid grid-cols-3 gap-2 rounded-xl bg-gray-50 px-3 py-2 text-center dark:bg-gray-900">
                <Stat label="24h" value={total ?? 0} />
                <Stat label="falhas" value={failed ?? 0} tone={failed > 0 ? 'rose' : null} />
                <Stat label="sucesso" value={rate === null ? '—' : `${rate}%`} tone={rate === null ? null : rate >= 95 ? 'emerald' : rate >= 80 ? 'amber' : 'rose'} />
            </div>

            {warnings.length > 0 && (
                <button type="button" onClick={() => onOpen('mapping')} className="mx-4 mt-2 flex items-center gap-1.5 rounded-lg bg-amber-50 px-2.5 py-1.5 text-left text-[11px] text-amber-800 hover:bg-amber-100 dark:bg-amber-950/30 dark:text-amber-200">
                    <Icon name="triangle-exclamation" />
                    <span className="truncate">{warnings.length === 1 ? warnings[0].message : `${warnings.length} pendências no mapeamento`}</span>
                </button>
            )}

            <footer className="mt-auto flex items-center gap-2 border-t border-gray-100 px-4 py-2.5 dark:border-gray-800">
                <span className="text-[11px] text-gray-400">Último evento {relativeTime(webhook.last_received_at)}</span>
                <div className="ml-auto flex items-center gap-1">
                    <button type="button" onClick={copy} className={`inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-medium transition ${copied ? 'bg-emerald-100 text-emerald-700' : 'text-gray-500 hover:bg-gray-100 hover:text-indigo-700 dark:hover:bg-gray-800'}`} title={webhook.receive_url}>
                        <Icon name={copied ? 'check' : 'link'} />
                        {copied ? 'Copiada' : 'URL'}
                    </button>
                    <button type="button" onClick={() => onOpen('events')} className="rounded-md p-1.5 text-xs text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800" title="Eventos">
                        <Icon name="list-ul" />
                    </button>
                    <button type="button" onClick={onDelete} className="rounded-md p-1.5 text-xs text-gray-400 hover:bg-rose-50 hover:text-rose-600" title="Excluir">
                        <Icon name="trash" />
                    </button>
                    <ToggleSwitch checked={active} onChange={onToggle} aria-label={active ? 'Pausar webhook' : 'Ativar webhook'} />
                </div>
            </footer>
        </article>
    );
}

function Stat({ label, value, tone = null }) {
    const tones = { rose: 'text-rose-600', emerald: 'text-emerald-600', amber: 'text-amber-600' };

    return (
        <div>
            <p className={`text-sm font-semibold ${tone ? tones[tone] : 'text-gray-900 dark:text-white'}`}>{value}</p>
            <p className="text-[10px] uppercase tracking-wide text-gray-400">{label}</p>
        </div>
    );
}

function EmptyState({ onCreate }) {
    const steps = [
        { icon: 'link', title: 'Gere a URL', text: 'Cada webhook tem URL própria e segredo HMAC.' },
        { icon: 'satellite-dish', title: 'Capture um evento', text: 'O primeiro evento real vira a amostra para mapear.' },
        { icon: 'diagram-project', title: 'Ligue os campos', text: 'Arraste do JSON recebido para os campos do ERP.' },
        { icon: 'code-branch', title: 'Condicione ações', text: 'Se for X cria isso, se for Y atualiza aquilo.' },
    ];

    return (
        <div className="mx-auto max-w-4xl rounded-3xl border border-gray-200 bg-gradient-to-br from-white via-indigo-50/40 to-violet-50/60 px-8 py-12 text-center dark:border-gray-800 dark:from-gray-950 dark:via-indigo-950/20 dark:to-violet-950/20">
            <span className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-indigo-500 to-violet-500 text-xl text-white shadow-lg">
                <Icon name="tower-broadcast" />
            </span>
            <h2 className="mt-4 text-lg font-semibold text-gray-900 dark:text-white">Receba dados de outros sistemas sem programar</h2>
            <p className="mx-auto mt-1 max-w-xl text-sm text-gray-500 dark:text-gray-400">
                O sistema de origem envia o evento; o ERP valida a assinatura, mapeia os campos e cria ou atualiza clientes, vendas, títulos e mais.
            </p>
            <div className="mt-8 grid gap-4 text-left sm:grid-cols-2 lg:grid-cols-4">
                {steps.map((step, index) => (
                    <div key={step.title} className="rounded-2xl border border-white/80 bg-white/80 p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900/70">
                        <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                            <Icon name={step.icon} />
                        </span>
                        <p className="mt-2 text-sm font-semibold text-gray-900 dark:text-white">{index + 1}. {step.title}</p>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{step.text}</p>
                    </div>
                ))}
            </div>
            <button type="button" onClick={onCreate} className="mt-8 inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500">
                <Icon name="plus" />
                Criar primeiro webhook
            </button>
        </div>
    );
}
