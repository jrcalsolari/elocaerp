import { useLayoutEffect } from 'react';
import { usePage } from '@inertiajs/react';
import { guessModalParentRoute, isFormModalRoute, resolveWorkspaceRoute, workspaceRoutesMatch } from '@/config/routePresentation';
import { resolveTabMeta } from '@/config/routeTabs';
import HelpRail from '@/Components/Help/HelpRail';
import { WorkspaceTabScopeProvider } from '@/contexts/WorkspaceTabScopeContext';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';

/* Sem h-full: em tabela o main precisa crescer e rolar; em kanban o flex-1 + CSS :has basta. */
const PAGE_CLASS = 'router-alive-page flex min-h-0 min-w-0 w-full flex-1 flex-col';

/**
 * RouterAlive: uma instância montada por aba; inativas ficam ocultas (keep-alive).
 * @see https://bhuh12.github.io/vue-router-tab/api/router-alive.html
 */
export default function WorkspaceTabPageHost({ Component, pageProps, pageKey }) {
    const { component: componentName } = usePage();
    const currentRoute = typeof route === 'function' ? route().current() : null;
    const workspaceCurrent = currentRoute ? resolveWorkspaceRoute(currentRoute) : null;
    const { tabs, activeTabKey, ensureTab, registerActivePage, getPageCache, cacheVersion } = useWorkspaceTabs();

    useLayoutEffect(() => {
        if (!Component || !componentName || !currentRoute) {
            return;
        }

        if (isFormModalRoute(currentRoute)) {
            const parentRoute = guessModalParentRoute(currentRoute);
            const parentMeta = resolveTabMeta(parentRoute);
            ensureTab({
                route: parentRoute,
                title: parentMeta.title,
                icon: parentMeta.icon,
                tabKey: parentMeta.tabKey,
                closable: parentMeta.closable !== false,
            });
        } else if (currentRoute === 'construtor.pages.show' && pageProps?.page?.slug) {
            const meta = resolveTabMeta(workspaceCurrent);
            ensureTab({
                route: currentRoute,
                title: pageProps.page.menu_label || pageProps.page.name || meta.title,
                icon: pageProps.page.icon || meta.icon,
                tabKey: `construtor.page.${pageProps.page.slug}`,
                closable: meta.closable !== false,
                href:
                    typeof route === 'function'
                        ? route('construtor.pages.show', pageProps.page.slug)
                        : null,
            });
        } else {
            const meta = resolveTabMeta(workspaceCurrent);
            ensureTab({
                route: currentRoute,
                title: meta.title,
                icon: meta.icon,
                tabKey: meta.tabKey,
                closable: meta.closable !== false,
            });
        }

        registerActivePage({
            Component,
            pageProps,
            pageKey,
            componentName,
            href: window.location.pathname,
        });
    }, [
        Component,
        componentName,
        pageProps,
        pageProps?.page?.slug,
        pageKey,
        registerActivePage,
        ensureTab,
        currentRoute,
        workspaceCurrent,
    ]);

    void cacheVersion;

    if (!Component) {
        return null;
    }

    return (
        <>
            {tabs.map((tab) => {
                const cached = getPageCache(tab.tabKey);
                const isActive = tab.tabKey === activeTabKey;

                if (!cached?.Component) {
                    if (!isActive) {
                        return null;
                    }

                    const tabRoute = resolveWorkspaceRoute(tab.route);

                    if (!workspaceCurrent || !workspaceRoutesMatch(workspaceCurrent, tabRoute)) {
                        return null;
                    }

                    return (
                        <div
                            key={tab.tabKey}
                            className={PAGE_CLASS}
                            data-workspace-tab={tab.tabKey}
                        >
                            <WorkspaceTabScopeProvider isActive tabKey={tab.tabKey}>
                                <Component {...pageProps} key={pageKey} />
                                <HelpRail />
                            </WorkspaceTabScopeProvider>
                        </div>
                    );
                }

                const PageComponent = cached.Component;

                return (
                    <div
                        key={tab.tabKey}
                        className={`${PAGE_CLASS}${isActive ? '' : ' hidden'}`}
                        aria-hidden={!isActive}
                        inert={!isActive ? true : undefined}
                        data-workspace-tab={tab.tabKey}
                    >
                        <WorkspaceTabScopeProvider isActive={isActive} tabKey={tab.tabKey}>
                            <PageComponent {...cached.pageProps} key={cached.pageKey} />
                            <HelpRail />
                        </WorkspaceTabScopeProvider>
                    </div>
                );
            })}
        </>
    );
}
