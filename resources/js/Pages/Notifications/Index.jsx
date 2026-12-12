import ListSummaryChips from '@/Components/ListSummaryChips';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import NotificationReader, { openNotificationUrl } from '@/Components/NotificationReader';
import PaginationNav from '@/Components/PaginationNav';
import AppShell from '@/Layouts/AppShell';
import { useWorkspaceTabScope } from '@/contexts/WorkspaceTabScopeContext';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { reloadListData } from '@/utils/workspacePartialVisit';
import { plainPreview } from '@/utils/richContent';
import { formatMessageTimestamp } from '@/utils/datetime';
import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const LIST_KEYS = ['notifications', 'counts', 'filters'];

function emptyLabel(status) {
    if (status === 'unread') {
        return 'Nenhuma notificação não lida';
    }

    if (status === 'read') {
        return 'Nenhuma notificação lida';
    }

    return 'Nenhuma notificação';
}

export default function Index({ notifications, filters, counts }) {
    const userId = usePage().props.auth?.user?.id;
    const { isActive } = useWorkspaceTabScope();
    const status = filters?.status ?? 'all';
    const rows = notifications?.data ?? [];
    const page = notifications?.current_page ?? 1;
    const [reading, setReading] = useState(null);
    const [readerOpen, setReaderOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const statusRef = useRef(status);
    const pageRef = useRef(page);
    const isActiveRef = useRef(isActive);
    const leftTab = useRef(false);

    statusRef.current = status;
    pageRef.current = page;
    isActiveRef.current = isActive;

    const refreshList = useCallback(() => {
        if (typeof route !== 'function' || route().current() !== 'notifications.index') {
            return;
        }

        reloadListData(
            { status: statusRef.current, page: pageRef.current },
            LIST_KEYS,
        );
    }, []);

    const handleRealtime = useCallback(() => {
        if (!isActiveRef.current) {
            return;
        }

        refreshList();
    }, [refreshList]);

    useTenantChannel(userId ? `notifications.${userId}` : null, '.notification.created', handleRealtime);
    useTenantChannel(userId ? `notifications.${userId}` : null, '.notification.updated', handleRealtime);

    const pageUrl = usePage().url;

    useEffect(() => {
        if (!isActive) {
            leftTab.current = true;

            return;
        }

        if (!leftTab.current) {
            return;
        }

        if (typeof route !== 'function' || route().current() !== 'notifications.index') {
            return;
        }

        leftTab.current = false;
        refreshList();
    }, [isActive, pageUrl, refreshList]);

    const applyStatus = (next) => {
        reloadListData({ status: next, page: 1 }, LIST_KEYS);
    };

    const submit = (url) => {
        router.post(url, { status, page }, {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            onStart: () => setBusy(true),
            onFinish: () => setBusy(false),
        });
    };

    const openItem = (item) => {
        setReading(item);
        setReaderOpen(true);

        if (item.unread) {
            submit(route('notifications.read', item.id));
        }
    };

    const chips = [
        { key: 'all', label: 'Todas', value: counts?.all ?? 0, tone: 'slate', active: status === 'all', onClick: () => applyStatus('all') },
        { key: 'unread', label: 'Não lidas', value: counts?.unread ?? 0, tone: 'rose', active: status === 'unread', onClick: () => applyStatus('unread') },
        { key: 'read', label: 'Lidas', value: counts?.read ?? 0, tone: 'green', active: status === 'read', onClick: () => applyStatus('read') },
    ];

    return (
        <>
            <Head title="Notificações" />
            <AppShell
                header={(
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Notificações</h1>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                O sino mostra só as não lidas. Aqui ficam todas.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => submit(route('notifications.mark-read'))}
                            disabled={busy || (counts?.unread ?? 0) === 0}
                            className="rounded-lg bg-indigo-600 px-3 py-2 text-sm font-medium text-white hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Marcar todas como lidas
                        </button>
                    </div>
                )}
            >
            <div className="mx-auto flex w-full max-w-3xl flex-col gap-4">
                <ListSummaryChips items={chips} className="mb-0" />

                {rows.length === 0 ? (
                    <div className="rounded-lg border border-dashed border-gray-200 px-4 py-12 text-center dark:border-gray-700">
                        <i className="fa-regular fa-bell mb-2 text-xl text-gray-300 dark:text-gray-600" aria-hidden />
                        <p className="text-sm text-gray-500 dark:text-gray-400">{emptyLabel(status)}</p>
                    </div>
                ) : (
                    <ul className="divide-y divide-gray-100 overflow-hidden rounded-lg border border-gray-200 bg-white dark:divide-gray-800 dark:border-gray-700 dark:bg-gray-900" role="list">
                        {rows.map((item) => {
                            const preview = plainPreview(item.body);

                            return (
                                <li key={item.id} className="flex flex-col gap-3 px-4 py-3 sm:flex-row sm:items-start">
                                    <button
                                        type="button"
                                        onClick={() => openItem(item)}
                                        className="min-w-0 flex-1 text-left"
                                        aria-label={`Ler notificação: ${item.title}`}
                                    >
                                        <span className="flex items-start gap-2">
                                            {item.unread ? (
                                                <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-rose-600" aria-hidden />
                                            ) : (
                                                <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-transparent" aria-hidden />
                                            )}
                                            <span className="min-w-0">
                                                <span className={`block text-sm font-medium ${item.unread ? 'text-gray-900 dark:text-gray-100' : 'text-gray-600 dark:text-gray-300'}`}>
                                                    {item.title}
                                                </span>
                                                {preview ? (
                                                    <span className="mt-0.5 line-clamp-2 block text-xs text-gray-500 dark:text-gray-400">{preview}</span>
                                                ) : null}
                                                <span className="mt-1 block text-[11px] text-gray-400 dark:text-gray-500">
                                                    {formatMessageTimestamp(item.created_at)}
                                                    {item.unread ? ' · Não lida' : ' · Lida'}
                                                </span>
                                            </span>
                                        </span>
                                    </button>
                                    <div className="flex shrink-0 flex-wrap gap-2 sm:justify-end">
                                        {item.unread ? (
                                            <button
                                                type="button"
                                                onClick={() => submit(route('notifications.read', item.id))}
                                                disabled={busy}
                                                className="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                                            >
                                                Marcar como lida
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => submit(route('notifications.mark-unread', item.id))}
                                                disabled={busy}
                                                className="rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                                            >
                                                Marcar como não lida
                                            </button>
                                        )}
                                        {item.url ? (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    if (item.unread) {
                                                        submit(route('notifications.read', item.id));
                                                    }

                                                    openNotificationUrl(item.url);
                                                }}
                                                className="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-500"
                                            >
                                                Abrir registro
                                            </button>
                                        ) : null}
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}

                {(notifications?.last_page ?? 1) > 1 ? (
                    <div className="flex justify-end">
                        <PaginationNav
                            links={notifications.links ?? []}
                            onPageChange={(nextPage) => reloadListData({ status, page: nextPage }, LIST_KEYS)}
                        />
                    </div>
                ) : null}
            </div>
                <SpecListAssistant
                    route="notifications.index"
                    entityType="user_notification"
                    title="Assistente de notificações"
                    subtitle="Resumo do que chegou e do que pede ação"
                    suggestions={['Resuma minhas notificações não lidas', 'O que chegou hoje que precisa de ação?', 'Notificações sobre chamados desta semana']}
                    emptyHint="Peça um resumo da sua caixa; eu leio só as suas notificações."
                    onReloadList={() => router.reload({ only: ['notifications', 'counts'], preserveScroll: true })}
                />
            </AppShell>
            <NotificationReader item={reading} show={readerOpen} onClose={() => setReaderOpen(false)} />
        </>
    );
}
