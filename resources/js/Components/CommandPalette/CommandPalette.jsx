import Icon from '@/Components/Icon';
import { cockpitVoiceShortcutLabel } from '@/config/cockpitVoice';
import { resolveTabMeta } from '@/config/routeTabs';
import { useCockpitVoice } from '@/contexts/CockpitVoiceContext';
import { useCommandPaletteSearch } from '@/hooks/useCommandPaletteSearch';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { modalReloadOnlyForRoute, queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

function ShortcutBadge({ children }) {
    return (
        <kbd className="rounded border border-gray-200 bg-gray-50 px-1.5 py-0.5 text-[10px] font-medium text-gray-500 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300">
            {children}
        </kbd>
    );
}

function ResultRow({ item, active, onMouseEnter, onClick }) {
    return (
        <button
            type="button"
            role="option"
            aria-selected={active}
            onMouseEnter={onMouseEnter}
            onClick={onClick}
            className={`flex w-full items-center gap-3 rounded-lg px-3 py-2.5 text-left transition ${
                active
                    ? 'bg-indigo-50 text-indigo-900 dark:bg-indigo-950/60 dark:text-indigo-100'
                    : 'text-gray-800 hover:bg-gray-50 dark:text-gray-100 dark:hover:bg-gray-800/80'
            }`}
        >
            <span
                className={`flex h-8 w-8 shrink-0 items-center justify-center rounded-md ${
                    active
                        ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900 dark:text-indigo-200'
                        : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'
                }`}
            >
                <Icon name={item.icon} className="text-sm" />
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-medium">{item.title}</span>
                <span className="block truncate text-xs text-gray-500 dark:text-gray-400">{item.subtitle}</span>
            </span>
        </button>
    );
}

export default function CommandPalette({ open, onClose }) {
    const inputRef = useRef(null);
    const listRef = useRef(null);
    const { openTab } = useWorkspaceTabs();
    const { requestOpen: requestVoiceOpen } = useCockpitVoice();
    const agentName = usePage().props.cockpitVoiceAgentName ?? 'Gia';
    const { query, setQuery, loading, groups, flatItems, hasQuery, isEmpty } = useCommandPaletteSearch(open);
    const [activeIndex, setActiveIndex] = useState(0);
    const voiceShortcut = cockpitVoiceShortcutLabel();

    useEffect(() => {
        setActiveIndex(0);
    }, [query, flatItems.length]);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            inputRef.current?.focus();
            inputRef.current?.select();
        }, 0);

        return () => window.clearTimeout(timer);
    }, [open]);

    const executeItem = useCallback(
        (item) => {
            if (!item) {
                return;
            }

            if (item.type === 'screen' && item.external) {
                const href = typeof route === 'function' ? route(item.route) : null;

                if (href) {
                    window.open(href, '_blank', 'noopener,noreferrer');
                }

                onClose();
                return;
            }

            if (item.type === 'screen') {
                openTab({
                    route: item.route,
                    title: item.title,
                    icon: item.icon,
                });
                onClose();
                return;
            }

            if (item.type === 'partner' || item.type === 'product') {
                const meta = resolveTabMeta(item.indexRoute);

                queueWorkspaceModal({
                    routeName: item.indexRoute,
                    type: 'show',
                    recordId: item.recordId,
                    reloadOnly: modalReloadOnlyForRoute(item.indexRoute),
                });

                openTab({
                    route: item.indexRoute,
                    title: meta.title,
                    icon: meta.icon,
                });

                router.visit(route(item.indexRoute), {
                    preserveState: false,
                });

                onClose();
            }
        },
        [onClose, openTab],
    );

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                onClose();
                return;
            }

            if (flatItems.length === 0) {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                setActiveIndex((index) => (index + 1) % flatItems.length);
                return;
            }

            if (event.key === 'ArrowUp') {
                event.preventDefault();
                setActiveIndex((index) => (index - 1 + flatItems.length) % flatItems.length);
                return;
            }

            if (event.key === 'Enter') {
                event.preventDefault();
                const item = flatItems[activeIndex];
                if (item) {
                    executeItem(item);
                }
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, [activeIndex, executeItem, flatItems, onClose, open]);

    useEffect(() => {
        const list = listRef.current;
        if (!list) {
            return;
        }

        const activeElement = list.querySelector('[aria-selected="true"]');
        activeElement?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex, groups]);

    if (!open) {
        return null;
    }

    let runningIndex = 0;

    return (
        <div className="fixed inset-0 z-[75] flex items-start justify-center bg-slate-950/50 px-4 pt-[12vh] backdrop-blur-sm">
            <button
                type="button"
                aria-label="Fechar busca"
                className="absolute inset-0"
                onClick={onClose}
            />

            <div
                role="dialog"
                aria-modal="true"
                aria-label="Busca global"
                className="relative z-10 flex w-full max-w-xl flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-900"
            >
                <div className="flex items-center gap-3 border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                    <Icon name="magnifying-glass" className="text-gray-400" />
                    <input
                        ref={inputRef}
                        type="search"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        placeholder="Buscar telas, clientes, produtos…"
                        className="min-w-0 flex-1 border-0 bg-transparent text-sm text-gray-900 outline-none placeholder:text-gray-400 dark:text-gray-100"
                        autoComplete="off"
                        spellCheck={false}
                    />
                    {loading && (
                        <Icon name="circle-notch" className="animate-spin text-gray-400" />
                    )}
                </div>

                <div ref={listRef} className="max-h-[min(50vh,420px)] overflow-y-auto px-2 py-2" role="listbox">
                    {!hasQuery && (
                        <p className="px-3 py-2 text-xs text-gray-500 dark:text-gray-400">
                            Digite para buscar parceiros e produtos, ou escolha uma tela abaixo.
                        </p>
                    )}

                    {hasQuery && isEmpty && (
                        <p className="px-3 py-6 text-center text-sm text-gray-500 dark:text-gray-400">
                            Nenhum resultado para &ldquo;{query.trim()}&rdquo;.
                        </p>
                    )}

                    {groups.map((group) => (
                        <div key={group.key} className="mb-2 last:mb-0">
                            <p className="px-3 py-1.5 text-[10px] font-semibold uppercase tracking-wide text-gray-400">
                                {group.label}
                            </p>
                            <div className="space-y-0.5">
                                {group.items.map((item) => {
                                    const itemIndex = runningIndex;
                                    runningIndex += 1;

                                    return (
                                        <ResultRow
                                            key={item.id}
                                            item={item}
                                            active={itemIndex === activeIndex}
                                            onMouseEnter={() => setActiveIndex(itemIndex)}
                                            onClick={() => executeItem(item)}
                                        />
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-t border-gray-200 px-4 py-2 text-[11px] text-gray-500 dark:border-gray-700 dark:text-gray-400">
                    <div className="flex flex-wrap items-center gap-2">
                        <ShortcutBadge>↑↓</ShortcutBadge>
                        <span>navegar</span>
                        <ShortcutBadge>Enter</ShortcutBadge>
                        <span>abrir</span>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => {
                                onClose();
                                requestVoiceOpen({ welcome: false });
                            }}
                            className="inline-flex items-center gap-1.5 transition hover:text-indigo-600 dark:hover:text-indigo-400"
                        >
                            <ShortcutBadge>{voiceShortcut}</ShortcutBadge>
                            <span>{agentName}</span>
                        </button>
                        <ShortcutBadge>Esc</ShortcutBadge>
                        <span>fechar</span>
                    </div>
                </div>
            </div>
        </div>
    );
}
