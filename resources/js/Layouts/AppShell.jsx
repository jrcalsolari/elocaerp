import ApplicationLogo from '@/Components/ApplicationLogo';
import AppTopBar from '@/Components/AppTopBar';
import NotificationBell from '@/Components/NotificationBell';
import CompanyOnboardingWizard from '@/Components/Onboarding/CompanyOnboardingWizard';
import OnboardingPendingBanner from '@/Components/Onboarding/OnboardingPendingBanner';
import SidebarShortcutsHint from '@/Components/SidebarShortcutsHint';
import UserAccountMenu from '@/Components/UserAccountMenu';
import WorkspaceTabBar from '@/Components/WorkspaceTabBar';
import { useHoistedPage } from '@/contexts/HoistedPageContext';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { guessModalParentRoute, isFormModalRoute, resolveWorkspaceRoute } from '@/config/routePresentation';
import {
    isSidebarGroupActive,
    isWorkspaceTabActive,
    recentSidebarTabs,
    resolveSidebarMenu,
    resolveTabMeta,
} from '@/config/routeTabs';
import useSidebarCollapsed, { SIDEBAR_MAX_WIDTH, SIDEBAR_MIN_WIDTH } from '@/hooks/useSidebarCollapsed';
import { Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const DEPTH_PADDING = ['px-3', 'pl-7 pr-2', 'pl-11 pr-2', 'pl-14 pr-2'];

function itemClassName({ collapsed, depth, active }) {
    const padding = collapsed
        ? 'justify-center px-2 py-2'
        : `gap-2 py-1.5 text-left ${DEPTH_PADDING[Math.min(depth, DEPTH_PADDING.length - 1)]}`;

    const tone = active
        ? 'bg-[#243758] text-white dark:bg-indigo-950 dark:text-indigo-300'
        : 'text-slate-200 hover:bg-white/[0.06] dark:text-gray-200 dark:hover:bg-gray-800';

    return `flex w-full min-w-0 items-center rounded-md text-sm transition-colors ${padding} ${tone}`;
}

function itemTitle(item) {
    return item.title || item.label;
}

function sidebarItemHref(item) {
    if (item.href) {
        return item.href;
    }

    if (!item.route || typeof route !== 'function') {
        return null;
    }

    try {
        return route(item.route);
    } catch {
        return null;
    }
}

function construtorMenuSectionMatchesGroup(menuSection, groupSection) {
    if (!menuSection) {
        return groupSection === 'Relatórios' || groupSection === 'Hub Relatórios';
    }

    if (menuSection === 'Relatórios') {
        return groupSection === 'Hub Relatórios';
    }

    return menuSection === groupSection;
}

function SidebarNavLink({ item, collapsed, activeTabKey, openTab, depth = 0 }) {
    const active = item.tabKey
        ? item.tabKey === activeTabKey
        : item.route
          ? isWorkspaceTabActive(item.route, activeTabKey)
          : false;
    const className = itemClassName({ collapsed, depth, active });
    const icon = (
        <i className={`fa-solid fa-${item.icon} shrink-0 ${collapsed ? 'text-base' : 'text-[13px]'}`} />
    );

    if (item.external) {
        const href = sidebarItemHref(item);

        return (
            <a
                href={href || '#'}
                target="_blank"
                rel="noopener noreferrer"
                title={itemTitle(item)}
                data-sidebar-route={item.route}
                className={className}
            >
                {icon}
                {!collapsed && <span className="truncate">{item.label}</span>}
                {!collapsed && (
                    <i className="fa-solid fa-arrow-up-right-from-square ml-auto text-[10px] opacity-60" />
                )}
            </a>
        );
    }

    const handleClick = () => {
        if (item.href && item.tabKey && item.route) {
            openTab({
                route: item.route,
                title: item.label,
                icon: item.icon,
                tabKey: item.tabKey,
                href: item.href,
            });

            return;
        }

        if (item.href) {
            window.location.href = item.href;
            return;
        }

        openTab({
            route: item.route,
            title: item.label,
            icon: item.icon,
        });
    };

    return (
        <button
            type="button"
            title={itemTitle(item)}
            data-sidebar-route={item.route}
            onClick={handleClick}
            className={className}
        >
            {icon}
            {!collapsed && <span className="truncate">{item.label}</span>}
        </button>
    );
}

function SidebarNavHeading({ label, depth }) {
    return (
        <p
            className={`pt-2 pb-0.5 text-[10px] font-semibold uppercase tracking-wide text-slate-400 first:pt-0.5 ${
                DEPTH_PADDING[Math.min(depth, DEPTH_PADDING.length - 1)]
            }`}
        >
            {label}
        </p>
    );
}

function SidebarNavNode({ item, collapsed, activeTabKey, openTab, depth = 0, onRequestExpand }) {
    if (item.heading) {
        if (collapsed) {
            return null;
        }

        return <SidebarNavHeading label={item.heading} depth={depth} />;
    }

    if (item.children?.length) {
        return (
            <SidebarNavGroup
                item={item}
                collapsed={collapsed}
                activeTabKey={activeTabKey}
                openTab={openTab}
                depth={depth}
                onRequestExpand={onRequestExpand}
            />
        );
    }

    return (
        <SidebarNavLink
            item={item}
            collapsed={collapsed}
            activeTabKey={activeTabKey}
            openTab={openTab}
            depth={depth}
        />
    );
}

function SidebarNavGroup({ item, collapsed, activeTabKey, openTab, depth = 0, extraChildren = [], onRequestExpand }) {
    const children = [...(item.children ?? []), ...extraChildren];
    const groupActive = isSidebarGroupActive({ ...item, children }, activeTabKey);
    const [open, setOpen] = useState(groupActive);

    useEffect(() => {
        if (groupActive) {
            setOpen(true);
        }
    }, [groupActive]);

    const handleHeaderClick = () => {
        if (collapsed) {
            onRequestExpand?.();
            setOpen(true);
            return;
        }

        setOpen((value) => !value);
    };

    return (
        <div className="space-y-0.5">
            <button
                type="button"
                title={itemTitle(item)}
                aria-expanded={!collapsed && open}
                onClick={handleHeaderClick}
                className={itemClassName({ collapsed, depth, active: groupActive })}
            >
                <i className={`fa-solid fa-${item.icon} shrink-0 ${collapsed ? 'text-base' : 'text-[13px]'}`} />
                {!collapsed && <span className="truncate">{item.label}</span>}
                {!collapsed && (
                    <i className={`fa-solid fa-chevron-${open ? 'down' : 'right'} ml-auto text-[10px] opacity-60`} />
                )}
            </button>
            {!collapsed && open && (
                <div className={`space-y-0.5 ${depth === 0 ? 'ml-3 border-l border-white/10 dark:border-gray-700' : ''}`}>
                    {children.map((child) => (
                        <SidebarNavNode
                            key={child.heading ? `heading-${child.heading}` : (child.href ?? child.route ?? child.label)}
                            item={child}
                            collapsed={false}
                            activeTabKey={activeTabKey}
                            openTab={openTab}
                            depth={depth + 1}
                            onRequestExpand={onRequestExpand}
                        />
                    ))}
                </div>
            )}
        </div>
    );
}

function SidebarRecents({ tabs, collapsed, activeTabKey, openTab }) {
    const recents = recentSidebarTabs(tabs);

    if (recents.length === 0) {
        return null;
    }

    return (
        <div className="pt-1" data-sidebar-section="Recentes">
            {collapsed && <div className="my-1.5 border-t border-white/10 dark:border-gray-700" aria-hidden />}
            {!collapsed && <SidebarNavHeading label="Recentes" depth={0} />}
            <div className="space-y-0.5">
                {recents.map((tab) => (
                    <SidebarNavLink
                        key={tab.tabKey}
                        item={{
                            route: tab.route,
                            label: tab.title,
                            icon: tab.icon,
                            title: tab.title,
                        }}
                        collapsed={collapsed}
                        activeTabKey={activeTabKey}
                        openTab={openTab}
                    />
                ))}
            </div>
        </div>
    );
}

function SidebarNav({
    menuGroups,
    construtorMenu,
    collapsed,
    activeTabKey,
    openTab,
    workspaceTabs = [],
    onRequestExpand,
    onNavigate,
}) {
    const handleOpenTab = (tab) => {
        openTab(tab);
        onNavigate?.();
    };

    return (
        <nav
            className={`sidebar-scroll min-h-0 flex-1 overflow-y-auto overflow-x-hidden ${
                collapsed ? 'space-y-1 p-2' : 'space-y-0.5 p-2'
            }`}
        >
            {menuGroups.map((group, groupIndex) => {
                const extraChildren = construtorMenu
                    .filter((item) => construtorMenuSectionMatchesGroup(item.section, group.section))
                    .map((item) => ({
                        route: item.route,
                        label: item.label,
                        icon: item.icon,
                        href: route('construtor.pages.show', item.slug),
                        tabKey: `construtor.page.${item.slug}`,
                    }));
                const flatten = group.collapsible === false;
                const showHeading = flatten && !group.hideHeading && !collapsed && group.section;

                return (
                    <div key={group.section} data-sidebar-section={group.section}>
                        {collapsed && groupIndex > 0 && (
                            <div className="my-1.5 border-t border-white/10 dark:border-gray-700" aria-hidden />
                        )}
                        {flatten ? (
                            <div className="space-y-0.5">
                                {showHeading && <SidebarNavHeading label={group.section} depth={0} />}
                                {group.items.map((item) => (
                                    <SidebarNavNode
                                        key={item.route ?? item.label}
                                        item={item}
                                        collapsed={collapsed}
                                        activeTabKey={activeTabKey}
                                        openTab={handleOpenTab}
                                        onRequestExpand={onRequestExpand}
                                    />
                                ))}
                                {extraChildren.map((item) => (
                                    <SidebarNavLink
                                        key={item.href ?? item.route}
                                        item={item}
                                        collapsed={collapsed}
                                        activeTabKey={activeTabKey}
                                        openTab={handleOpenTab}
                                    />
                                ))}
                            </div>
                        ) : (
                            <SidebarNavGroup
                                item={{
                                    label: group.section,
                                    icon: group.icon,
                                    children: group.items,
                                }}
                                extraChildren={extraChildren}
                                collapsed={collapsed}
                                activeTabKey={activeTabKey}
                                openTab={handleOpenTab}
                                onRequestExpand={onRequestExpand}
                            />
                        )}
                    </div>
                );
            })}
            <SidebarRecents
                tabs={workspaceTabs}
                collapsed={collapsed}
                activeTabKey={activeTabKey}
                openTab={handleOpenTab}
            />
        </nav>
    );
}

function AppShellInner({ header, children, bare = false, fillMain = false }) {
    const pageProps = usePage().props;
    const user = pageProps.auth?.user;
    const onboardingProps = pageProps.onboarding ?? {};
    const menuGroups = resolveSidebarMenu(
        Boolean(user?.is_master),
        pageProps.auth?.permissions ?? [],
        pageProps.sidebarViewPermissions ?? {},
    );
    const construtorMenu = pageProps.construtorMenu ?? [];
    const { activeTabKey, ensureTab, ensureTabExists, openTab, tabs } = useWorkspaceTabs();
    const hoisted = useHoistedPage();
    const currentRoute = typeof route === 'function' ? route().current() : null;
    const workspaceRoute = currentRoute ? resolveWorkspaceRoute(currentRoute) : null;
    const tabMeta = workspaceRoute ? resolveTabMeta(workspaceRoute) : null;
    const publishedConstrutorSlug =
        currentRoute === 'construtor.pages.show' ? pageProps.page?.slug : null;
    const dynamicTabTitle =
        currentRoute === 'construtor.studio.show'
            ? pageProps.page?.name
            : currentRoute === 'construtor.pages.show'
              ? pageProps.page?.menu_label || pageProps.page?.name
              : null;
    const { collapsed, toggle, setCollapsed, width, setWidth, displayWidth, resizing, startResize } = useSidebarCollapsed();
    const [mobileNavOpen, setMobileNavOpen] = useState(false);

    useEffect(() => {
        if (hoisted || !currentRoute || !tabMeta) {
            return;
        }

        if (isFormModalRoute(currentRoute)) {
            ensureTabExists({ route: guessModalParentRoute(currentRoute) });
            return;
        }

        const publishedIcon =
            currentRoute === 'construtor.pages.show' ? pageProps.page?.icon || tabMeta.icon : tabMeta.icon;

        ensureTab({
            route: currentRoute,
            title: dynamicTabTitle || tabMeta.title,
            icon: publishedIcon,
            tabKey: publishedConstrutorSlug ? `construtor.page.${publishedConstrutorSlug}` : tabMeta.tabKey,
            closable: tabMeta.closable !== false,
            href:
                publishedConstrutorSlug && typeof route === 'function'
                    ? route('construtor.pages.show', publishedConstrutorSlug)
                    : null,
        });
    }, [
        hoisted,
        currentRoute,
        dynamicTabTitle,
        ensureTab,
        ensureTabExists,
        pageProps.page?.icon,
        pageProps.page?.slug,
        publishedConstrutorSlug,
        tabMeta,
    ]);

    useEffect(() => {
        if (!mobileNavOpen) {
            return undefined;
        }

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                setMobileNavOpen(false);
            }
        };

        document.addEventListener('keydown', onKeyDown);
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        return () => {
            document.removeEventListener('keydown', onKeyDown);
            document.body.style.overflow = previousOverflow;
        };
    }, [mobileNavOpen]);

    const pageInset = bare ? '' : ' p-4 sm:p-6';

    if (hoisted) {
        return (
            <div className={fillMain ? 'flex h-full min-h-0 min-w-0 flex-col overflow-hidden' : 'min-w-0 w-full'}>
                {header && (
                    <header
                        className="shrink-0 border-b border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900"
                        data-tour="tour-list-toolbar"
                    >
                        <div className="px-4 py-2 sm:px-5">{header}</div>
                    </header>
                )}
                <div className={fillMain ? `flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden${pageInset}` : `min-w-0 w-full${pageInset}`}>
                    {children}
                </div>
            </div>
        );
    }

    return (
        <div className={`flex h-screen overflow-hidden bg-gray-100 dark:bg-gray-950 ${resizing ? 'select-none' : ''}`}>
            <aside
                style={{ width: displayWidth }}
                data-tour="tour-sidebar"
                className={`relative hidden h-screen shrink-0 flex-col border-r border-[#1e2d42] bg-[#152032] dark:border-gray-700 dark:bg-gray-900 md:flex ${
                    resizing ? '' : 'transition-[width] duration-200 ease-in-out'
                }`}
            >
                <div
                    className={`flex h-10 shrink-0 items-center border-b border-white/10 dark:border-gray-700 ${
                        collapsed ? 'justify-center px-2' : 'justify-between px-3'
                    }`}
                >
                    <Link
                        href="/"
                        className={`flex items-center gap-2 ${collapsed ? 'justify-center' : ''}`}
                        title="Gestão Hub"
                    >
                        <ApplicationLogo variant="dark" className="h-5 w-auto shrink-0" />
                        {!collapsed && (
                            <span className="font-semibold text-slate-100 dark:text-gray-100">Gestão Hub</span>
                        )}
                    </Link>
                    {!collapsed && (
                        <button
                            type="button"
                            onClick={toggle}
                            className="rounded-md p-1.5 text-slate-400 hover:bg-white/10 hover:text-white dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                            title="Recolher menu"
                            aria-label="Recolher menu"
                        >
                            <i className="fa-solid fa-angles-left text-sm" />
                        </button>
                    )}
                </div>

                {collapsed && (
                    <div className="flex shrink-0 justify-center border-b border-white/10 py-2 dark:border-gray-700">
                        <button
                            type="button"
                            onClick={toggle}
                            className="rounded-md p-1.5 text-slate-400 hover:bg-white/10 hover:text-white dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                            title="Expandir menu"
                            aria-label="Expandir menu"
                        >
                            <i className="fa-solid fa-angles-right text-sm" />
                        </button>
                    </div>
                )}

                <div
                    role="slider"
                    aria-orientation="vertical"
                    aria-label="Largura do menu"
                    tabIndex={0}
                    aria-valuemin={SIDEBAR_MIN_WIDTH}
                    aria-valuemax={SIDEBAR_MAX_WIDTH}
                    aria-valuenow={displayWidth}
                    title="Arraste para redimensionar"
                    onPointerDown={startResize}
                    onKeyDown={(event) => {
                        if (collapsed) {
                            return;
                        }
                        if (event.key === 'ArrowRight') {
                            event.preventDefault();
                            setWidth(width + 16);
                        }
                        if (event.key === 'ArrowLeft') {
                            event.preventDefault();
                            setWidth(width - 16);
                        }
                        if (event.key === 'Home') {
                            event.preventDefault();
                            setWidth(SIDEBAR_MIN_WIDTH);
                        }
                        if (event.key === 'End') {
                            event.preventDefault();
                            setWidth(SIDEBAR_MAX_WIDTH);
                        }
                    }}
                    className="absolute inset-y-0 right-0 z-20 w-1.5 cursor-col-resize touch-none hover:bg-indigo-400/50 active:bg-indigo-500/60"
                />
                {resizing && <div className="fixed inset-0 z-50 cursor-col-resize" aria-hidden />}

                <SidebarNav
                    menuGroups={menuGroups}
                    construtorMenu={construtorMenu}
                    collapsed={collapsed}
                    activeTabKey={activeTabKey}
                    openTab={openTab}
                    workspaceTabs={tabs}
                    onRequestExpand={() => setCollapsed(false)}
                />

                <SidebarShortcutsHint collapsed={collapsed} />
            </aside>

            {mobileNavOpen && (
                <div className="fixed inset-0 z-[80] md:hidden" role="dialog" aria-modal="true" aria-labelledby="app-mobile-sidebar-title">
                    <button
                        type="button"
                        className="absolute inset-0 bg-gray-900/40 dark:bg-black/60"
                        aria-label="Fechar menu"
                        onClick={() => setMobileNavOpen(false)}
                    />
                    <aside
                        id="app-mobile-sidebar"
                        className="relative flex h-full w-[min(20rem,86vw)] flex-col border-r border-[#1e2d42] bg-[#152032] shadow-xl dark:border-gray-700 dark:bg-gray-900"
                    >
                        <div className="flex h-10 shrink-0 items-center justify-between border-b border-white/10 px-3 dark:border-gray-700">
                            <Link href="/" className="flex items-center gap-2" title="Gestão Hub">
                                <ApplicationLogo variant="dark" className="h-5 w-auto shrink-0" />
                                <span id="app-mobile-sidebar-title" className="font-semibold text-slate-100 dark:text-gray-100">
                                    Gestão Hub
                                </span>
                            </Link>
                            <button
                                type="button"
                                onClick={() => setMobileNavOpen(false)}
                                className="rounded-md p-1.5 text-slate-400 hover:bg-white/10 hover:text-white dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                                title="Fechar menu"
                                aria-label="Fechar menu"
                            >
                                <i className="fa-solid fa-xmark text-sm" />
                            </button>
                        </div>
                        <SidebarNav
                            menuGroups={menuGroups}
                            construtorMenu={construtorMenu}
                            collapsed={false}
                            activeTabKey={activeTabKey}
                            openTab={openTab}
                            workspaceTabs={tabs}
                            onNavigate={() => setMobileNavOpen(false)}
                        />
                        <SidebarShortcutsHint collapsed={false} />
                    </aside>
                </div>
            )}

            <div className="flex min-h-0 min-w-0 flex-1 flex-col overflow-hidden">
                <div className="flex items-center justify-between border-b border-gray-200 bg-white px-3 md:hidden dark:border-gray-700 dark:bg-gray-900">
                    <div className="flex min-w-0 items-center gap-1">
                        <button
                            type="button"
                            onClick={() => setMobileNavOpen(true)}
                            className="rounded-md p-2 text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-gray-100"
                            title="Abrir menu"
                            aria-label="Abrir menu"
                            aria-expanded={mobileNavOpen}
                            aria-controls="app-mobile-sidebar"
                        >
                            <i className="fa-solid fa-bars text-base" />
                        </button>
                        <Link href="/" className="flex items-center gap-2 py-2">
                            <ApplicationLogo className="h-6 w-auto shrink-0" />
                            <span className="font-semibold text-gray-800 dark:text-gray-100">Gestão Hub</span>
                        </Link>
                    </div>
                    <div className="flex items-center gap-0.5">
                        <NotificationBell />
                        <UserAccountMenu user={user} variant="dropdown" />
                    </div>
                </div>
                <div className="hidden md:block" data-tour="tour-header">
                    <AppTopBar />
                </div>
                <div className="min-w-0 md:hidden" data-tour="tour-tabs">
                    <WorkspaceTabBar />
                </div>
                {header && (
                    <header
                        className="border-b border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900"
                        data-tour="tour-list-toolbar"
                    >
                        <div className="px-4 py-2 sm:px-5">{header}</div>
                    </header>
                )}
                <main
                    scroll-region=""
                    className={`min-h-0 min-w-0 flex-1${fillMain ? ' flex flex-col overflow-hidden' : ' overflow-x-auto overflow-y-auto'}${pageInset}`}
                    data-tour-surface="screen"
                >
                    {onboardingProps.showPendingNotice ? <OnboardingPendingBanner /> : null}
                    {children}
                </main>
            </div>
            {bare && onboardingProps.showWizard ? <CompanyOnboardingWizard /> : null}
        </div>
    );
}

export default function AppShell({ header, children, bare = false, fillMain = false }) {
    return <AppShellInner header={header} bare={bare} fillMain={fillMain}>{children}</AppShellInner>;
}
