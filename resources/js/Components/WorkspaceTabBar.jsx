import { useCallback, useEffect, useRef, useState } from 'react';
import WorkspaceTabContextMenu from '@/Components/WorkspaceTabContextMenu';
import { isCockpitTab } from '@/config/routeTabs';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';

const iconMap = {
    gauge: 'fa-gauge-high',
    users: 'fa-users',
    file: 'fa-file',
};

function tabIconClass(icon) {
    if (iconMap[icon]) {
        return iconMap[icon];
    }

    return icon ? `fa-${icon}` : iconMap.file;
}

export default function WorkspaceTabBar({ embedded = false }) {
    const {
        tabs,
        activeTabKey,
        switchTab,
        closeTab,
        closeOtherTabs,
        closeAllTabs,
        closeTabsToRight,
        closeTabsToLeft,
        reorderTabs,
    } = useWorkspaceTabs();
    const scrollRef = useRef(null);
    const [contextMenu, setContextMenu] = useState(null);
    const [draggedTabKey, setDraggedTabKey] = useState(null);
    const [dropTargetKey, setDropTargetKey] = useState(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);

    const pinnedTabs = tabs.filter((tab) => isCockpitTab(tab));
    const scrollableTabs = tabs.filter((tab) => !isCockpitTab(tab));

    const updateScrollState = useCallback(() => {
        const element = scrollRef.current;

        if (!element) {
            return;
        }

        const { scrollLeft, scrollWidth, clientWidth } = element;
        const overflow = scrollWidth > clientWidth + 1;

        setCanScrollLeft(overflow && scrollLeft > 0);
        setCanScrollRight(overflow && scrollLeft + clientWidth < scrollWidth - 1);
    }, []);

    useEffect(() => {
        const element = scrollRef.current;

        if (!element) {
            return undefined;
        }

        updateScrollState();
        element.addEventListener('scroll', updateScrollState, { passive: true });

        const observer = new ResizeObserver(updateScrollState);
        observer.observe(element);

        return () => {
            element.removeEventListener('scroll', updateScrollState);
            observer.disconnect();
        };
    }, [scrollableTabs, updateScrollState]);

    useEffect(() => {
        const element = scrollRef.current;

        if (!element || !activeTabKey) {
            return;
        }

        const activeEl = element.querySelector(`[data-workspace-tab-key="${activeTabKey}"]`);
        activeEl?.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
    }, [activeTabKey, scrollableTabs.length]);

    const scrollTabs = (direction) => {
        const element = scrollRef.current;

        if (!element) {
            return;
        }

        element.scrollBy({
            left: direction * Math.max(160, Math.round(element.clientWidth * 0.65)),
            behavior: 'smooth',
        });
    };

    const hasOverflow = canScrollLeft || canScrollRight;

    const renderTab = (tab) => {
        const active = tab.tabKey === activeTabKey;
        const icon = tabIconClass(tab.icon);
        const isDragging = draggedTabKey === tab.tabKey;
        const isDropTarget = dropTargetKey === tab.tabKey && draggedTabKey !== tab.tabKey;
        const pinned = isCockpitTab(tab);

        return (
            <div
                key={tab.tabKey}
                data-workspace-tab-key={tab.tabKey}
                draggable={!pinned}
                onDragStart={(event) => handleDragStart(event, tab)}
                onDragEnd={handleDragEnd}
                onDragOver={(event) => handleDragOver(event, tab)}
                onDragLeave={() => setDropTargetKey(null)}
                onDrop={(event) => handleDrop(event, tab)}
                onContextMenu={(event) => openContextMenu(event, tab)}
                className={`group relative flex max-w-[13rem] shrink-0 items-stretch border-b-2 ${
                    pinned ? 'cursor-default' : 'cursor-grab active:cursor-grabbing'
                } ${isDragging ? 'opacity-40' : ''} ${
                    isDropTarget
                        ? 'ring-2 ring-inset ring-indigo-400 dark:ring-indigo-500'
                        : ''
                } ${
                    active
                        ? 'border-indigo-600 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950/60 dark:text-indigo-300'
                        : 'border-transparent text-gray-500 hover:bg-gray-50 hover:text-gray-800 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-100'
                }`}
            >
                <button
                    type="button"
                    draggable={false}
                    title={tab.title}
                    className="flex min-w-0 items-center gap-1.5 px-2.5 text-[13px] leading-none"
                    onClick={() => switchTab(tab)}
                >
                    <i className={`fa-solid ${icon} shrink-0 text-[11px] opacity-70`} />
                    <span className="min-w-0 truncate">{tab.title}</span>
                </button>
                {tab.closable && (
                    <button
                        type="button"
                        draggable={false}
                        className="flex items-center pr-1.5 pl-0.5 text-gray-400 hover:text-gray-700 dark:hover:text-gray-200"
                        onClick={(event) => {
                            event.stopPropagation();
                            closeTab(tab.tabKey);
                        }}
                        aria-label="Fechar aba"
                        title="Fechar aba"
                    >
                        <span className="flex h-4 w-4 items-center justify-center rounded text-xs leading-none hover:bg-gray-200 dark:hover:bg-gray-700">
                            ×
                        </span>
                    </button>
                )}
            </div>
        );
    };

    const openContextMenu = (event, tab) => {
        event.preventDefault();
        setContextMenu({ x: event.clientX, y: event.clientY, tab });
    };

    const handleDragStart = (event, tab) => {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', tab.tabKey);
        setDraggedTabKey(tab.tabKey);
    };

    const handleDragEnd = () => {
        setDraggedTabKey(null);
        setDropTargetKey(null);
    };

    const handleDragOver = (event, tab) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';

        if (tab.tabKey !== draggedTabKey) {
            setDropTargetKey(tab.tabKey);
        }
    };

    const handleDrop = (event, tab) => {
        event.preventDefault();
        const fromKey = event.dataTransfer.getData('text/plain');

        if (fromKey && fromKey !== tab.tabKey) {
            reorderTabs(fromKey, tab.tabKey);
        }

        setDraggedTabKey(null);
        setDropTargetKey(null);
    };

    const arrowButtonClass =
        'flex h-full w-7 shrink-0 items-center justify-center text-gray-400 transition hover:bg-gray-50 hover:text-indigo-600 disabled:pointer-events-none disabled:opacity-30 dark:text-gray-500 dark:hover:bg-gray-800 dark:hover:text-indigo-300';

    return (
        <>
            <div
                className={`flex h-full min-w-0 w-full items-stretch ${
                    embedded
                        ? ''
                        : 'h-10 shrink-0 border-b border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900'
                }`}
            >
                {hasOverflow && (
                    <button
                        type="button"
                        onClick={() => scrollTabs(-1)}
                        disabled={!canScrollLeft}
                        aria-label="Abas anteriores"
                        title="Abas anteriores"
                        className={arrowButtonClass}
                    >
                        <i className="fa-solid fa-chevron-left text-[10px]" aria-hidden />
                    </button>
                )}

                {pinnedTabs.length > 0 && (
                    <div className="flex shrink-0 items-stretch border-r border-gray-200 pr-px dark:border-gray-700">
                        {pinnedTabs.map(renderTab)}
                    </div>
                )}

                <div
                    ref={scrollRef}
                    data-tour="tour-tabs"
                    className="tabs-scroll flex min-w-0 flex-1 items-stretch gap-px overflow-x-auto scroll-smooth px-1"
                >
                    {scrollableTabs.map(renderTab)}
                </div>

                {hasOverflow && (
                    <button
                        type="button"
                        onClick={() => scrollTabs(1)}
                        disabled={!canScrollRight}
                        aria-label="Próximas abas"
                        title="Próximas abas"
                        className={arrowButtonClass}
                    >
                        <i className="fa-solid fa-chevron-right text-[10px]" aria-hidden />
                    </button>
                )}
            </div>

            <WorkspaceTabContextMenu
                menu={contextMenu}
                tabs={tabs}
                onClose={() => setContextMenu(null)}
                onCloseTab={closeTab}
                onCloseOtherTabs={closeOtherTabs}
                onCloseTabsToRight={closeTabsToRight}
                onCloseTabsToLeft={closeTabsToLeft}
                onCloseAllTabs={closeAllTabs}
            />
        </>
    );
}
