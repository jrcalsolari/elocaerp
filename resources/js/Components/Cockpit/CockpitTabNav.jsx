import ToolbarDropdown from '@/Components/ToolbarDropdown';
import { overflowDropdownTabs } from '@/utils/cockpitTabOverflow';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

function sameIdList(left, right) {
    return left.length === right.length && left.every((id, index) => id === right[index]);
}

function collectHiddenTabIds(container) {
    if (!container) {
        return [];
    }

    const containerRect = container.getBoundingClientRect();
    const hidden = [];

    container.querySelectorAll('[data-tab-id]').forEach((button) => {
        const rect = button.getBoundingClientRect();
        const fullyVisible =
            rect.width > 0 &&
            rect.left >= containerRect.left - 1 &&
            rect.right <= containerRect.right + 1;

        if (!fullyVisible) {
            hidden.push(button.getAttribute('data-tab-id'));
        }
    });

    return hidden;
}

export default function CockpitTabNav({ tabs = [], activeTab, onTabChange }) {
    const scrollRef = useRef(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);
    const [hiddenTabIds, setHiddenTabIds] = useState([]);

    const updateScrollState = useCallback(() => {
        const element = scrollRef.current;

        if (!element) {
            return;
        }

        const { scrollLeft, scrollWidth, clientWidth } = element;
        const overflow = scrollWidth > clientWidth + 1;

        setCanScrollLeft(overflow && scrollLeft > 0);
        setCanScrollRight(overflow && scrollLeft + clientWidth < scrollWidth - 1);
        setHiddenTabIds((previous) => {
            const hidden = collectHiddenTabIds(element);

            return sameIdList(previous, hidden) ? previous : hidden;
        });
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
    }, [tabs, updateScrollState]);

    useEffect(() => {
        const element = scrollRef.current;

        if (!element) {
            return;
        }

        const activeButton = element.querySelector(`[data-tab-id="${activeTab}"]`);
        activeButton?.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
    }, [activeTab, tabs]);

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
    const overflowTabs = useMemo(
        () => overflowDropdownTabs(tabs, hiddenTabIds),
        [hiddenTabIds, tabs],
    );

    return (
        <div className="rounded-xl border border-gray-200/80 bg-white/80 p-1.5 shadow-sm backdrop-blur-sm dark:border-gray-800 dark:bg-gray-900/70">
            <div className="flex min-w-0 items-center gap-0.5">
                {hasOverflow && (
                    <button
                        type="button"
                        onClick={() => scrollTabs(-1)}
                        disabled={!canScrollLeft}
                        aria-label="Abas anteriores"
                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-700 disabled:pointer-events-none disabled:opacity-30 dark:hover:bg-indigo-950/50"
                    >
                        <i className="fa-solid fa-chevron-left text-[11px]" aria-hidden />
                    </button>
                )}

                <nav
                    ref={scrollRef}
                    className="tabs-scroll flex min-w-0 flex-1 gap-1 overflow-x-auto py-0.5"
                    aria-label="Abas do cockpit"
                >
                    {tabs.map((tab) => {
                        const isActive = activeTab === tab.id;

                        return (
                            <button
                                key={tab.id}
                                type="button"
                                data-tab-id={tab.id}
                                onClick={() => onTabChange(tab.id)}
                                className={`flex shrink-0 items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-[13px] font-medium transition ${
                                    isActive
                                        ? 'bg-gradient-to-r from-indigo-600 to-violet-600 text-white shadow-md shadow-indigo-500/25'
                                        : 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-gray-300 dark:hover:bg-indigo-950/40 dark:hover:text-indigo-200'
                                }`}
                            >
                                {tab.icon && (
                                    <i className={`fa-solid fa-${tab.icon} text-xs opacity-90`} aria-hidden />
                                )}
                                {tab.label}
                            </button>
                        );
                    })}
                </nav>

                {hasOverflow && (
                    <button
                        type="button"
                        onClick={() => scrollTabs(1)}
                        disabled={!canScrollRight}
                        aria-label="Próximas abas"
                        className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-700 disabled:pointer-events-none disabled:opacity-30 dark:hover:bg-indigo-950/50"
                    >
                        <i className="fa-solid fa-chevron-right text-[11px]" aria-hidden />
                    </button>
                )}

                {overflowTabs.length > 0 && (
                    <ToolbarDropdown
                        align="right"
                        menuClassName="z-[80] max-h-80 overflow-y-auto"
                        trigger={
                            <button
                                type="button"
                                aria-label="Mais abas do cockpit"
                                title="Mais abas"
                                className="flex shrink-0 items-center gap-1.5 rounded-lg border border-gray-200 bg-white px-2.5 py-1.5 text-[13px] font-medium text-gray-700 transition hover:bg-indigo-50 hover:text-indigo-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-indigo-950/40"
                            >
                                Mais
                                <i className="fa-solid fa-chevron-down text-[10px]" aria-hidden />
                            </button>
                        }
                    >
                        {(close) =>
                            overflowTabs.map((tab) => (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => {
                                        onTabChange(tab.id);
                                        close();
                                    }}
                                    className={`flex w-full items-center gap-2 px-3 py-2 text-left text-sm transition hover:bg-indigo-50 hover:text-indigo-700 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200 ${
                                        activeTab === tab.id
                                            ? 'bg-indigo-50 font-medium text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-200'
                                            : 'text-gray-700 dark:text-gray-200'
                                    }`}
                                >
                                    {tab.icon && (
                                        <i className={`fa-solid fa-${tab.icon} w-4 text-xs opacity-80`} aria-hidden />
                                    )}
                                    {tab.label}
                                </button>
                            ))
                        }
                    </ToolbarDropdown>
                )}
            </div>
        </div>
    );
}
