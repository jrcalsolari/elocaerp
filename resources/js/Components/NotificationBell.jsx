import NotificationReader from '@/Components/NotificationReader';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { plainPreview } from '@/utils/richContent';
import { formatMessageTimestamp } from '@/utils/datetime';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

function postNotification(url, payload = {}) {
    return fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        body: JSON.stringify(payload),
    }).then((response) => {
        if (!response.ok) {
            throw new Error('Não foi possível atualizar a notificação.');
        }

        return response.json().catch(() => ({}));
    });
}

function normalizeNotification(payload) {
    if (!payload || typeof payload !== 'object') {
        return null;
    }

    const id = String(payload.id ?? payload.uuid ?? `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`);
    const title = payload.title ?? payload.subject ?? 'Notificação';
    const body = payload.body ?? payload.message ?? payload.text ?? '';
    const createdAt = payload.created_at ?? payload.createdAt ?? new Date().toISOString();
    const url = typeof payload.url === 'string' && payload.url.trim() !== '' ? payload.url.trim() : null;
    const unread = payload.unread === undefined ? true : Boolean(payload.unread);

    return { id, title, body, url, createdAt, unread };
}

function NotificationPanel({ items, unreadCount, loaded, onClose, onOpen, onMarkAll, onViewAll, suspended, triggerRef }) {
    const ref = useRef(null);
    const [coords, setCoords] = useState({ top: 0, right: 8 });
    const hiddenCount = Math.max(0, unreadCount - items.length);

    useLayoutEffect(() => {
        const update = () => {
            const trigger = triggerRef.current;

            if (!trigger) {
                return;
            }

            const rect = trigger.getBoundingClientRect();
            setCoords({
                top: rect.bottom + 4,
                right: Math.max(8, window.innerWidth - rect.right),
            });
        };

        update();
        window.addEventListener('resize', update);

        return () => window.removeEventListener('resize', update);
    }, [triggerRef]);

    useEffect(() => {
        const handleClick = (event) => {
            if (suspended || ref.current?.contains(event.target) || triggerRef.current?.contains(event.target)) {
                return;
            }

            if (event.target instanceof Element && event.target.closest('[data-notification-reader]')) {
                return;
            }

            onClose();
        };
        const handleEscape = (event) => {
            if (event.key === 'Escape' && !suspended) {
                onClose();
            }
        };

        document.addEventListener('mousedown', handleClick);
        document.addEventListener('keydown', handleEscape);

        return () => {
            document.removeEventListener('mousedown', handleClick);
            document.removeEventListener('keydown', handleEscape);
        };
    }, [onClose, suspended, triggerRef]);

    return createPortal(
        <div
            ref={ref}
            role="dialog"
            aria-label="Notificações"
            style={{ top: coords.top, right: coords.right }}
            className="fixed z-[100] w-[min(24rem,calc(100vw-1rem))] overflow-hidden rounded-lg border border-gray-200 bg-white shadow-lg dark:border-gray-700 dark:bg-gray-900"
        >
            <div className="flex items-center justify-between gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-800">
                <p className="text-sm font-medium text-gray-800 dark:text-gray-100">Não lidas</p>
                <div className="flex items-center gap-1">
                    {unreadCount > 0 ? (
                        <button
                            type="button"
                            onClick={onMarkAll}
                            className="rounded-md px-2 py-1 text-xs font-medium text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                        >
                            Marcar todas como lidas
                        </button>
                    ) : null}
                    <button
                        type="button"
                        onClick={onViewAll}
                        className="rounded-md px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-950/40"
                    >
                        Ver todas
                    </button>
                </div>
            </div>
            {!loaded ? (
                <div className="px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400">Carregando...</div>
            ) : items.length === 0 ? (
                <div className="px-3 py-8 text-center">
                    <i className="fa-regular fa-bell mb-2 text-xl text-gray-300 dark:text-gray-600" aria-hidden />
                    <p className="text-sm text-gray-500 dark:text-gray-400">Nenhuma notificação não lida</p>
                </div>
            ) : (
                <ul className="max-h-96 overflow-y-auto py-1" role="list">
                    {items.map((item) => {
                        const preview = plainPreview(item.body);

                        return (
                            <li key={item.id} className="border-b border-gray-50 last:border-b-0 dark:border-gray-800">
                                <button
                                    type="button"
                                    onClick={() => onOpen(item)}
                                    className="w-full px-3 py-2 text-left hover:bg-gray-50 focus:bg-gray-50 focus:outline-none dark:hover:bg-gray-800/70 dark:focus:bg-gray-800/70"
                                    aria-label={`Ler notificação: ${item.title}`}
                                >
                                    <span className="flex items-start justify-between gap-2">
                                        <span className="line-clamp-2 text-sm font-medium text-gray-800 dark:text-gray-100">{item.title}</span>
                                        <i className="fa-solid fa-chevron-right mt-1 text-[10px] text-gray-300 dark:text-gray-600" aria-hidden />
                                    </span>
                                    {preview ? (
                                        <span className="mt-0.5 line-clamp-2 block text-xs text-gray-500 dark:text-gray-400">{preview}</span>
                                    ) : null}
                                    <span className="mt-1 block text-[11px] text-gray-400 dark:text-gray-500">
                                        {formatMessageTimestamp(item.createdAt)}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ul>
            )}
            {hiddenCount > 0 ? (
                <button
                    type="button"
                    onClick={onViewAll}
                    className="w-full border-t border-gray-100 px-3 py-2 text-center text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:border-gray-800 dark:text-indigo-300 dark:hover:bg-indigo-950/40"
                >
                    {`Ver mais ${hiddenCount} não ${hiddenCount === 1 ? 'lida' : 'lidas'}`}
                </button>
            ) : null}
        </div>,
        document.body,
    );
}

export default function NotificationBell() {
    const userId = usePage().props.auth?.user?.id;
    const { openTab } = useWorkspaceTabs();
    const [open, setOpen] = useState(false);
    const [items, setItems] = useState([]);
    const [unreadCount, setUnreadCount] = useState(0);
    const [loaded, setLoaded] = useState(false);
    const [reading, setReading] = useState(null);
    const [readerOpen, setReaderOpen] = useState(false);
    const triggerRef = useRef(null);
    const knownIds = useRef(new Set());
    const requestId = useRef(0);

    const applyFeed = useCallback((payload) => {
        const rows = (payload.data ?? [])
            .map((row) => normalizeNotification(row))
            .filter((row) => row && row.unread);

        knownIds.current = new Set(rows.map((row) => row.id));
        setItems(rows);
        setUnreadCount(Number(payload.meta?.unread_count ?? rows.length));
        setLoaded(true);
    }, []);

    const refreshUnread = useCallback(() => {
        if (!userId || typeof route !== 'function') {
            return;
        }

        const id = ++requestId.current;

        fetch(route('notifications.feed'), {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        })
            .then((response) => (response.ok ? response.json() : { data: [], meta: { unread_count: 0 } }))
            .then((payload) => {
                if (id !== requestId.current) {
                    return;
                }

                applyFeed(payload);
            })
            .catch(() => {
                if (id === requestId.current) {
                    setLoaded(true);
                }
            });
    }, [applyFeed, userId]);

    const handleCreated = useCallback((payload) => {
        const item = normalizeNotification(payload);

        if (!item || knownIds.current.has(item.id)) {
            return;
        }

        knownIds.current.add(item.id);
        requestId.current += 1;
        setItems((current) => [item, ...current].slice(0, 20));
        setUnreadCount((count) => count + 1);
    }, []);

    const handleUpdated = useCallback((payload) => {
        if (payload?.all_read) {
            knownIds.current.clear();
            requestId.current += 1;
            setItems([]);
            setUnreadCount(0);
        }

        refreshUnread();
    }, [refreshUnread]);

    useTenantChannel(userId ? `notifications.${userId}` : null, '.notification.created', handleCreated);
    useTenantChannel(userId ? `notifications.${userId}` : null, '.notification.updated', handleUpdated);

    useEffect(() => {
        refreshUnread();
    }, [refreshUnread]);

    useEffect(() => {
        if (open) {
            refreshUnread();
        }
    }, [open, refreshUnread]);

    const badgeLabel = unreadCount > 9 ? '9+' : String(unreadCount);
    const ariaLabel = unreadCount > 0
        ? `Notificações, ${unreadCount} não lidas`
        : 'Notificações';

    const markOneRead = useCallback((id) => {
        if (typeof route !== 'function') {
            return;
        }

        knownIds.current.delete(id);
        requestId.current += 1;
        setItems((current) => current.filter((item) => item.id !== id));
        setUnreadCount((count) => Math.max(0, count - 1));
        postNotification(route('notifications.read', id)).catch(() => refreshUnread());
    }, [refreshUnread]);

    const markAllRead = useCallback(() => {
        if (typeof route !== 'function') {
            return;
        }

        knownIds.current.clear();
        requestId.current += 1;
        setItems([]);
        setUnreadCount(0);
        postNotification(route('notifications.mark-read')).catch(() => refreshUnread());
    }, [refreshUnread]);

    const openInbox = useCallback(() => {
        setOpen(false);
        openTab({ route: 'notifications.index', title: 'Notificações', icon: 'bell' });
    }, [openTab]);

    const openItem = (item) => {
        setReading(item);
        setReaderOpen(true);
        markOneRead(item.id);
    };

    return (
        <div className="relative">
            <button
                ref={triggerRef}
                type="button"
                onClick={() => setOpen((value) => !value)}
                className="relative flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                title="Notificações"
                aria-label={ariaLabel}
                aria-expanded={open}
                aria-haspopup="dialog"
            >
                <i className="fa-solid fa-bell" aria-hidden />
                {unreadCount > 0 && (
                    <span
                        className="absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-semibold leading-none text-white"
                        aria-hidden
                    >
                        {badgeLabel}
                    </span>
                )}
            </button>
            {open && (
                <NotificationPanel
                    items={items}
                    unreadCount={unreadCount}
                    loaded={loaded}
                    onClose={() => setOpen(false)}
                    onOpen={openItem}
                    onMarkAll={markAllRead}
                    onViewAll={openInbox}
                    suspended={readerOpen}
                    triggerRef={triggerRef}
                />
            )}
            <NotificationReader item={reading} show={readerOpen} onClose={() => setReaderOpen(false)} />
        </div>
    );
}
