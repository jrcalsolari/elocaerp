import FormModalTabBar from '@/Components/Form/FormModalTabBar';
import { useFormModal } from '@/Layouts/FormModalLayout';
import { useCallback, useEffect, useRef, useState } from 'react';

function ModuleTabsNav({ tabs, activeTab, onTabChange }) {
    const scrollRef = useRef(null);
    const [canScrollLeft, setCanScrollLeft] = useState(false);
    const [canScrollRight, setCanScrollRight] = useState(false);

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

    return (
        <div className="flex min-w-0 items-center gap-0.5">
            {hasOverflow && (
                <button
                    type="button"
                    onClick={() => scrollTabs(-1)}
                    disabled={!canScrollLeft}
                    aria-label="Abas anteriores"
                    title="Abas anteriores"
                    className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-700 disabled:pointer-events-none disabled:opacity-30 dark:text-gray-400 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200"
                >
                    <i className="fa-solid fa-chevron-left text-[11px]" aria-hidden />
                </button>
            )}

            <nav
                ref={scrollRef}
                className="tabs-scroll flex min-w-0 flex-1 gap-1 overflow-x-auto py-1"
                aria-label="Abas do módulo"
            >
                {tabs.map((tab, index) => {
                    const isActive = activeTab === tab.id;
                    const prevSection = index > 0 ? tabs[index - 1]?.section : null;
                    const showSectionDivider = tab.section && tab.section !== prevSection;

                    return (
                        <div key={tab.id} className="flex shrink-0 items-center gap-2">
                            {showSectionDivider ? (
                                <span
                                    className="ml-1 select-none text-[10px] font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500"
                                    aria-hidden
                                >
                                    {tab.section === 'historico' ? 'Histórico' : 'Cadastro'}
                                </span>
                            ) : null}
                            <button
                                type="button"
                                data-tab-id={tab.id}
                                disabled={Boolean(tab.locked)}
                                title={tab.locked ? tab.lockedTitle : undefined}
                                onClick={() => {
                                    if (tab.locked) {
                                        return;
                                    }

                                    onTabChange(tab.id);
                                }}
                                className={`flex shrink-0 items-center gap-1.5 rounded-md px-2.5 py-1 text-[13px] font-medium transition ${
                                    tab.locked
                                        ? 'cursor-not-allowed opacity-45'
                                        : isActive
                                          ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-500/20 dark:bg-indigo-500'
                                          : 'text-gray-600 hover:bg-indigo-50 hover:text-indigo-700 dark:text-gray-400 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200'
                                }`}
                            >
                                {tab.icon && <i className={`fa-solid fa-${tab.icon} text-[11px] opacity-80`} />}
                                {tab.label}
                                {tab.badge != null && tab.badge !== '' && Number(tab.badge) > 0 && (
                                    <span
                                        className={`rounded-full px-1.5 py-px text-[10px] font-semibold leading-none ${
                                            isActive
                                                ? 'bg-white/20 text-white'
                                                : 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200'
                                        }`}
                                    >
                                        {tab.badge}
                                    </span>
                                )}
                            </button>
                        </div>
                    );
                })}
            </nav>

            {hasOverflow && (
                <button
                    type="button"
                    onClick={() => scrollTabs(1)}
                    disabled={!canScrollRight}
                    aria-label="Próximas abas"
                    title="Próximas abas"
                    className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-gray-500 transition hover:bg-indigo-50 hover:text-indigo-700 disabled:pointer-events-none disabled:opacity-30 dark:text-gray-400 dark:hover:bg-indigo-950/50 dark:hover:text-indigo-200"
                >
                    <i className="fa-solid fa-chevron-right text-[11px]" aria-hidden />
                </button>
            )}
        </div>
    );
}

export default function ModuleTabsShell({
    tabs,
    activeTab,
    onTabChange,
    children,
    sticky = null,
    contentClassName = '',
    className = '',
    tabsDataTour = null,
}) {
    const inModal = Boolean(useFormModal());
    const useModalTabBar = sticky ?? inModal;

    const tabNav = <ModuleTabsNav tabs={tabs} activeTab={activeTab} onTabChange={onTabChange} />;

    if (useModalTabBar) {
        return (
            <>
                <FormModalTabBar>{tabNav}</FormModalTabBar>
                <div>{children}</div>
            </>
        );
    }

    return (
        <div className={className || undefined}>
            <div
                className="shrink-0 border-b border-gray-200 dark:border-gray-800"
                {...(tabsDataTour ? { 'data-tour': tabsDataTour } : {})}
            >
                {tabNav}
            </div>
            <div className={contentClassName ? contentClassName : 'pt-3'} scroll-region="">
                {children}
            </div>
        </div>
    );
}
