import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { router } from '@inertiajs/react';
import { guessModalParentRoute, isFormModalRoute, resolveWorkspaceRoute, workspaceRoutesMatch } from '@/config/routePresentation';
import {
    COCKPIT_TAB_KEY,
    createCockpitTab,
    isCockpitTab,
    resolveTabMeta,
    routeTabMeta,
} from '@/config/routeTabs';
import { stripEphemeralPageProps } from '@/utils/ephemeralFlash';
import {
    construtorPublishedPageSlugFromPath,
    construtorPublishedPageTabKey,
    workspacePathname,
} from '@/utils/workspaceTabUrl';

const STORAGE_KEY = 'gestaohub.workspace.tabs';
const ACTIVE_TAB_KEY = 'gestaohub.workspace.activeTab';
const MAX_CLOSABLE_TABS = 6;

/**
 * Props compartilhadas (HandleInertiaRequests::share) que refletem o estado global do tenant/usuário.
 * Ao reativar uma aba do cache, elas vêm da resposta mais recente — nunca do snapshot antigo da aba
 * (ex.: wizard de onboarding reaparecendo após concluído, menu com módulos desatualizados).
 */
const LIVE_SHARED_PROP_KEYS = [
    'auth',
    'onboarding',
    'companyModules',
    'tenantProfile',
    'construtorMenu',
    'sidebarViewPermissions',
    'fiscalEmissionReadiness',
];

function pickLiveSharedProps(pageProps) {
    const picked = {};

    for (const key of LIVE_SHARED_PROP_KEYS) {
        if (pageProps && Object.prototype.hasOwnProperty.call(pageProps, key)) {
            picked[key] = pageProps[key];
        }
    }

    return picked;
}

const WorkspaceTabsContext = createContext(null);

function workspaceHref(routeName) {
    if (typeof route !== 'function') {
        return null;
    }

    try {
        return workspacePathname(route(routeName));
    } catch {
        return null;
    }
}

function resolveWorkspaceTabKey(workspaceRoute, { tabKey = null, href = null } = {}) {
    if (tabKey) {
        return tabKey;
    }

    if (workspaceRoute === 'construtor.pages.show') {
        const fromHref = construtorPublishedPageTabKey(href) ?? construtorPublishedPageTabKey(workspacePathname());

        if (fromHref) {
            return fromHref;
        }
    }

    return resolveTabMeta(workspaceRoute).tabKey;
}

function normalizeWorkspaceTabs(tabs) {
    if (!Array.isArray(tabs)) {
        return [createCockpitTab()];
    }

    const seen = new Set();
    const others = [];

    for (const tab of tabs) {
        if (!tab?.route || tab.route === 'ai.chat.index' || isFormModalRoute(tab.route) || isCockpitTab(tab)) {
            continue;
        }

        const workspaceRoute = resolveWorkspaceRoute(tab.route);
        const meta = resolveTabMeta(workspaceRoute);
        const storedHref = workspacePathname(tab.href) || workspaceHref(workspaceRoute);
        const resolvedTabKey = resolveWorkspaceTabKey(workspaceRoute, {
            tabKey:
                tab.tabKey && tab.tabKey !== meta.tabKey
                    ? tab.tabKey
                    : null,
            href: storedHref,
        });

        if (seen.has(resolvedTabKey)) {
            continue;
        }

        seen.add(resolvedTabKey);

        others.push({
            ...tab,
            route: workspaceRoute,
            tabKey: resolvedTabKey,
            title: tab.title || meta.title,
            icon: meta.icon ?? tab.icon,
            closable: meta.closable !== false,
            href: storedHref,
        });
    }

    return [createCockpitTab(), ...others];
}

function loadTabs() {
    try {
        const raw = sessionStorage.getItem(STORAGE_KEY);
        if (!raw) {
            return [];
        }

        const parsed = JSON.parse(raw);
        if (!Array.isArray(parsed)) {
            return [];
        }

        return normalizeWorkspaceTabs(parsed);
    } catch {
        return [];
    }
}

function saveTabs(tabs) {
    sessionStorage.setItem(
        STORAGE_KEY,
        JSON.stringify(
            tabs.map(({ tabKey, route, title, icon, closable, href }) => ({
                tabKey,
                route,
                title,
                icon,
                closable,
                href,
            })),
        ),
    );
}

function saveActiveTabKey(tabKey) {
    sessionStorage.setItem(ACTIVE_TAB_KEY, tabKey);
}

function readMainScrollPosition() {
    const main = document.querySelector('main.min-h-0.flex-1.overflow-y-auto');

    return main ? main.scrollTop : window.scrollY;
}

function writeMainScrollPosition(value) {
    requestAnimationFrame(() => {
        const main = document.querySelector('main.min-h-0.flex-1.overflow-y-auto');

        if (main) {
            main.scrollTop = value;
            return;
        }

        window.scrollTo(0, value);
    });
}

function buildInitialTabs(workspaceRoute) {
    const href = workspacePathname();
    const meta = resolveTabMeta(workspaceRoute);
    const currentTab = {
        tabKey: meta.tabKey,
        route: workspaceRoute,
        title: meta.title,
        icon: meta.icon,
        closable: meta.closable !== false,
        href,
    };

    const hasStored = typeof sessionStorage !== 'undefined' && sessionStorage.getItem(STORAGE_KEY);
    let base = hasStored ? loadTabs() : [];

    if (!hasStored && workspaceRoute !== 'cockpit.index') {
        base = [currentTab];
    }

    const hasCurrentTab = base.some(
        (tab) => tab.tabKey === meta.tabKey || workspaceRoutesMatch(tab.route, workspaceRoute),
    );

    if (!hasCurrentTab && workspaceRoute) {
        base = [...base, currentTab];
    }

    return normalizeWorkspaceTabs(base);
}

function resolveInitialActiveTabKey(tabs, workspaceRoute, initialTabMeta) {
    const href = workspacePathname();
    const byHref = tabs.find((tab) => tab.href === href);

    if (byHref) {
        return byHref.tabKey;
    }

    const byRoute = tabs.find((tab) => workspaceRoutesMatch(tab.route, workspaceRoute));

    if (byRoute) {
        return byRoute.tabKey;
    }

    try {
        const stored = sessionStorage.getItem(ACTIVE_TAB_KEY);

        if (stored && tabs.some((tab) => tab.tabKey === stored)) {
            return stored;
        }
    } catch {
        // ignore
    }

    return initialTabMeta.tabKey;
}

/**
 * A resposta do servidor é desta aba? Compara a rota que gerou a página com a tela da aba. Rotas auxiliares
 * da mesma tela (sem aba própria, ex.: construtor.studio.save → construtor.index) também valem.
 */
function responseBelongsToTab(responseRoute, tabRoute) {
    if (!responseRoute || !tabRoute) {
        return true;
    }

    const responseWorkspace = resolveWorkspaceRoute(responseRoute);
    const tabWorkspace = resolveWorkspaceRoute(tabRoute);

    if (!responseWorkspace || !tabWorkspace || responseWorkspace === tabWorkspace) {
        return true;
    }

    if (routeTabMeta[responseWorkspace]) {
        return false;
    }

    return responseWorkspace.startsWith(tabWorkspace.replace(/\.index$/, '.'));
}

export function WorkspaceTabsProvider({ children, initialRoute }) {
    const workspaceRoute = resolveWorkspaceRoute(initialRoute);
    const initialTabMeta = resolveTabMeta(workspaceRoute);

    const pageCacheRef = useRef(new Map());
    const liveSharedPropsRef = useRef({});
    const scrollCacheRef = useRef(new Map());
    const activeTabKeyRef = useRef(null);
    const tabsRef = useRef([]);

    const [tabs, setTabsState] = useState(() => buildInitialTabs(workspaceRoute));

    const setTabs = useCallback((updater) => {
        setTabsState((prev) => normalizeWorkspaceTabs(typeof updater === 'function' ? updater(prev) : updater));
    }, []);

    const [activeTabKey, setActiveTabKeyState] = useState(() =>
        resolveInitialActiveTabKey(buildInitialTabs(workspaceRoute), workspaceRoute, initialTabMeta),
    );
    const [cacheVersion, setCacheVersion] = useState(0);

    activeTabKeyRef.current = activeTabKey;
    tabsRef.current = tabs;

    useEffect(() => {
        const tabExists = tabs.some((tab) => tab.tabKey === activeTabKey);

        if (!tabExists && initialTabMeta.tabKey) {
            activeTabKeyRef.current = initialTabMeta.tabKey;
            setActiveTabKeyState(initialTabMeta.tabKey);
            saveActiveTabKey(initialTabMeta.tabKey);
        }
    }, [tabs, activeTabKey, initialTabMeta.tabKey]);

    const setActiveTabKey = useCallback((tabKey) => {
        activeTabKeyRef.current = tabKey;
        setActiveTabKeyState(tabKey);
        saveActiveTabKey(tabKey);
    }, []);

    const bumpCache = useCallback(() => {
        setCacheVersion((value) => value + 1);
    }, []);

    const getPageCache = useCallback((tabKey) => pageCacheRef.current.get(tabKey) ?? null, []);

    const rememberTabScroll = useCallback((tabKey) => {
        if (!tabKey) {
            return;
        }

        scrollCacheRef.current.set(tabKey, readMainScrollPosition());
    }, []);

    const restoreTabScroll = useCallback((tabKey) => {
        if (!tabKey) {
            return;
        }

        writeMainScrollPosition(scrollCacheRef.current.get(tabKey) ?? 0);
    }, []);

    const forgetTabCache = useCallback((tabKey) => {
        pageCacheRef.current.delete(tabKey);
        scrollCacheRef.current.delete(tabKey);
        bumpCache();
    }, [bumpCache]);

    const registerActivePage = useCallback(({ Component, pageProps, pageKey, componentName, href }) => {
        liveSharedPropsRef.current = { ...liveSharedPropsRef.current, ...pickLiveSharedProps(pageProps) };

        const tabKey = activeTabKeyRef.current;

        if (!tabKey || !Component) {
            return;
        }

        const cleanHref = workspacePathname(href);

        const activeTab = tabsRef.current.find((tab) => tab.tabKey === tabKey);

        if (activeTab && typeof route === 'function') {
            const currentRoute = route().current();

            if (currentRoute) {
                const workspaceCurrent = resolveWorkspaceRoute(currentRoute);
                const workspaceTab = resolveWorkspaceRoute(activeTab.route);

                if (!workspaceRoutesMatch(workspaceCurrent, workspaceTab)) {
                    return;
                }
            }

            // Visita com preserveUrl (recarga feita por outra aba montada, redirect do servidor) mantém a URL da
            // aba ativa mas traz a página de outra tela: não pode virar o conteúdo desta aba.
            if (!responseBelongsToTab(pageProps?.responseRoute, activeTab.route)) {
                return;
            }
        }

        const storedProps = stripEphemeralPageProps(pageProps);
        const previous = pageCacheRef.current.get(tabKey);
        const cacheChanged =
            !previous
            || previous.Component !== Component
            || previous.pageKey !== pageKey
            || previous.href !== cleanHref
            || previous.componentName !== componentName
            || previous.pageProps !== storedProps;

        pageCacheRef.current.set(tabKey, {
            Component,
            pageProps: storedProps,
            pageKey,
            componentName,
            href: cleanHref,
        });

        const hrefChanged = activeTab?.href !== cleanHref;

        if (hrefChanged) {
            setTabs((prev) => {
                const target = prev.find((tab) => tab.tabKey === tabKey);

                if (!target || target.href === cleanHref) {
                    return prev;
                }

                return prev.map((tab) => (tab.tabKey === tabKey ? { ...tab, href: cleanHref } : tab));
            });
        }

        if (cacheChanged) {
            bumpCache();
        }
    }, [bumpCache, setTabs]);

    useEffect(() => {
        saveTabs(tabs);
    }, [tabs]);

    const syncInertiaToCache = useCallback((cached, onComplete) => {
        router.replace({
            url: workspacePathname(cached.href),
            component: cached.componentName,
            props: { ...stripEphemeralPageProps(cached.pageProps), ...liveSharedPropsRef.current },
            preserveScroll: false,
            preserveState: true,
            onFinish: onComplete,
        });
    }, []);

    const activateCachedTab = useCallback((tab) => {
        const cached = pageCacheRef.current.get(tab.tabKey);

        if (!cached?.Component || !cached?.href || !cached?.componentName) {
            return false;
        }

        setActiveTabKey(tab.tabKey);
        syncInertiaToCache(cached, () => restoreTabScroll(tab.tabKey));

        return true;
    }, [restoreTabScroll, setActiveTabKey, syncInertiaToCache]);

    const visitTab = useCallback((tab, replace = false) => {
        const href = workspacePathname(tab.href) || workspaceHref(tab.route);

        router.visit(href, {
            preserveState: true,
            preserveScroll: true,
            replace,
            onSuccess: () => {
                setActiveTabKey(tab.tabKey);
                restoreTabScroll(tab.tabKey);
            },
        });
    }, [restoreTabScroll, setActiveTabKey]);

    useEffect(() => {
        const tab = tabs.find((item) => item.tabKey === activeTabKey);

        if (!tab) {
            return;
        }

        const meta = resolveTabMeta(tab.route);
        const pageTitle = tab.title || meta.title;
        document.title = pageTitle ? `${pageTitle} - Gestão Hub` : 'Gestão Hub';
    }, [activeTabKey, tabs]);

    useEffect(() => {
        const handlePopState = () => {
            const href = workspacePathname();
            const currentTabs = tabsRef.current;
            const construtorSlug = construtorPublishedPageSlugFromPath(href);
            const tab =
                currentTabs.find((item) => item.href === href)
                ?? (construtorSlug
                    ? currentTabs.find((item) => item.tabKey === construtorPublishedPageTabKey(construtorSlug))
                    : null)
                ?? currentTabs.find((item) => {
                    if (typeof route !== 'function') {
                        return false;
                    }

                    try {
                        const routeName = route().current();

                        if (!routeName) {
                            return false;
                        }

                        const workspaceCurrent = resolveWorkspaceRoute(routeName);

                        if (workspaceCurrent === 'construtor.pages.show') {
                            return false;
                        }

                        return workspaceRoutesMatch(item.route, workspaceCurrent);
                    } catch {
                        return false;
                    }
                });

            if (!tab || tab.tabKey === activeTabKeyRef.current) {
                return;
            }

            rememberTabScroll(activeTabKeyRef.current);

            if (activateCachedTab(tab)) {
                return;
            }

            visitTab(tab, true);
        };

        window.addEventListener('popstate', handlePopState);

        return () => window.removeEventListener('popstate', handlePopState);
    }, [activateCachedTab, rememberTabScroll, visitTab]);

    const navigateToTab = useCallback((tab) => {
        if (!tab) {
            return;
        }

        rememberTabScroll(activeTabKey);

        if (activateCachedTab(tab)) {
            return;
        }

        visitTab(tab);
    }, [activateCachedTab, activeTabKey, rememberTabScroll, visitTab]);

    const removeTabs = useCallback(
        (predicate, focusTabKey = null) => {
            setTabs((prev) => {
                const removedKeys = prev.filter(predicate).map((tab) => tab.tabKey);
                const next = prev.filter((tab) => !predicate(tab));

                removedKeys.forEach((tabKey) => forgetTabCache(tabKey));

                if (next.length === prev.length || next.length === 0) {
                    return prev;
                }

                const activeStillOpen = next.some((tab) => tab.tabKey === activeTabKey);
                if (!activeStillOpen) {
                    const anchorIdx = prev.findIndex(
                        (tab) => tab.tabKey === (focusTabKey ?? activeTabKey),
                    );
                    const fallback =
                        next.find((tab) => tab.tabKey === focusTabKey) ??
                        next[Math.max(0, Math.min(anchorIdx, next.length - 1))];

                    navigateToTab(fallback);
                }

                return next;
            });
        },
        [activeTabKey, forgetTabCache, navigateToTab, setTabs],
    );

    const ensureTabExists = useCallback(({ route: routeName, title, icon, tabKey, closable = true, href = null }) => {
        const workspaceRoute = resolveWorkspaceRoute(routeName);
        const meta = resolveTabMeta(workspaceRoute);
        const cleanHref = href ? workspacePathname(href) : null;
        const key = resolveWorkspaceTabKey(workspaceRoute, { tabKey, href: cleanHref });

        setTabs((prev) => {
            const existing = prev.find((t) => t.tabKey === key);

            if (existing) {
                const nextTitle = title || existing.title;
                const nextHref = cleanHref || existing.href;
                const unchanged =
                    existing.title === nextTitle &&
                    existing.href === nextHref &&
                    existing.icon === (icon || existing.icon);

                if (unchanged) {
                    return prev;
                }

                return prev.map((tab) =>
                    tab.tabKey === key
                        ? {
                              ...tab,
                              title: nextTitle,
                              href: nextHref,
                              icon: icon || tab.icon,
                          }
                        : tab,
                );
            }

            const newTab = {
                tabKey: key,
                route: workspaceRoute,
                title: title || meta.title,
                icon: icon || meta.icon,
                closable: closable ?? meta.closable !== false,
                href: cleanHref || workspaceHref(workspaceRoute),
            };

            let next = [...prev, newTab];

            while (next.filter((tab) => tab.closable).length > MAX_CLOSABLE_TABS) {
                const oldest = next.find((tab) => tab.closable);

                if (!oldest) {
                    break;
                }

                forgetTabCache(oldest.tabKey);
                next = next.filter((tab) => tab.tabKey !== oldest.tabKey);
            }

            return next;
        });
    }, [forgetTabCache, setTabs]);

    const ensureTab = useCallback(({ route: routeName, title, icon, tabKey, closable = true, href = null }) => {
        const workspaceRoute = resolveWorkspaceRoute(routeName);
        const tabHref = href ? workspacePathname(href) : workspacePathname();
        const key = resolveWorkspaceTabKey(workspaceRoute, { tabKey, href: tabHref });

        ensureTabExists({ route: workspaceRoute, title, icon, tabKey: key, closable, href: tabHref });

        if (activeTabKeyRef.current !== key) {
            setActiveTabKey(key);
        }
    }, [ensureTabExists, setActiveTabKey]);

    const openTab = useCallback(({ route: routeName, title, icon, tabKey, closable = true, href = null }) => {
        if (isFormModalRoute(routeName)) {
            const parentRoute = guessModalParentRoute(routeName);
            const parentMeta = resolveTabMeta(parentRoute);
            const href = workspaceHref(routeName);

            rememberTabScroll(activeTabKey);
            ensureTabExists({
                route: parentRoute,
                title: parentMeta.title,
                icon: parentMeta.icon,
                tabKey: parentMeta.tabKey,
                closable: parentMeta.closable !== false,
            });

            if (href) {
                router.visit(href, {
                    preserveState: true,
                    preserveScroll: true,
                });
            }

            return;
        }

        const workspaceRoute = resolveWorkspaceRoute(routeName);
        const meta = resolveTabMeta(workspaceRoute);
        const tabHrefForKey = href ? workspacePathname(href) : null;
        const key = resolveWorkspaceTabKey(workspaceRoute, { tabKey, href: tabHrefForKey });
        const existing = tabs.find((tab) => tab.tabKey === key);

        if (existing) {
            rememberTabScroll(activeTabKey);
            setActiveTabKey(key);
            const tabHref = href ? workspacePathname(href) : existing.href;

            if (title || icon || tabHref) {
                ensureTabExists({
                    route: workspaceRoute,
                    title,
                    icon,
                    tabKey: key,
                    closable,
                    href: tabHref,
                });
            }

            const refreshed = title || tabHref ? { ...existing, title: title || existing.title, href: tabHref || existing.href } : existing;

            if (activateCachedTab(refreshed)) {
                return;
            }

            visitTab(refreshed);
            return;
        }

        rememberTabScroll(activeTabKey);
        setActiveTabKey(key);
        const tabHref = href ? workspacePathname(href) : null;
        ensureTabExists({ route: workspaceRoute, title, icon, tabKey: key, closable, href: tabHref });
        visitTab({
            tabKey: key,
            route: workspaceRoute,
            href: tabHref || workspaceHref(workspaceRoute),
        });
    }, [activateCachedTab, activeTabKey, ensureTabExists, rememberTabScroll, tabs, visitTab]);

    const closeTab = useCallback(
        (tabKey) => {
            removeTabs((tab) => tab.tabKey === tabKey && tab.closable, tabKey);
        },
        [removeTabs],
    );

    const closeOtherTabs = useCallback(
        (tabKey) => {
            removeTabs((tab) => tab.closable && tab.tabKey !== tabKey, tabKey);
        },
        [removeTabs],
    );

    const closeAllTabs = useCallback(() => {
        removeTabs((tab) => tab.closable, COCKPIT_TAB_KEY);
    }, [removeTabs]);

    const closeTabsToRight = useCallback(
        (tabKey) => {
            setTabs((prev) => {
                const index = prev.findIndex((tab) => tab.tabKey === tabKey);
                if (index === -1) {
                    return prev;
                }

                const removed = prev.filter((tab, tabIndex) => tabIndex > index && tab.closable);
                removed.forEach((tab) => forgetTabCache(tab.tabKey));

                const next = prev.filter((tab, tabIndex) => !(tabIndex > index && tab.closable));
                if (next.length === prev.length) {
                    return prev;
                }

                const activeStillOpen = next.some((tab) => tab.tabKey === activeTabKey);
                if (!activeStillOpen) {
                    navigateToTab(next.find((tab) => tab.tabKey === tabKey) ?? next[next.length - 1]);
                }

                return next;
            });
        },
        [activeTabKey, forgetTabCache, navigateToTab, setTabs],
    );

    const closeTabsToLeft = useCallback(
        (tabKey) => {
            setTabs((prev) => {
                const index = prev.findIndex((tab) => tab.tabKey === tabKey);
                if (index === -1) {
                    return prev;
                }

                const removed = prev.filter((tab, tabIndex) => tabIndex < index && tab.closable);
                removed.forEach((tab) => forgetTabCache(tab.tabKey));

                const next = prev.filter((tab, tabIndex) => !(tabIndex < index && tab.closable));
                if (next.length === prev.length) {
                    return prev;
                }

                const activeStillOpen = next.some((tab) => tab.tabKey === activeTabKey);
                if (!activeStillOpen) {
                    navigateToTab(next.find((tab) => tab.tabKey === tabKey) ?? next[0]);
                }

                return next;
            });
        },
        [activeTabKey, forgetTabCache, navigateToTab, setTabs],
    );

    const switchTab = useCallback(
        (tab) => {
            navigateToTab(tab);
        },
        [navigateToTab],
    );

    const reorderTabs = useCallback((fromKey, toKey) => {
        if (fromKey === toKey || fromKey === COCKPIT_TAB_KEY || toKey === COCKPIT_TAB_KEY) {
            return;
        }

        setTabs((prev) => {
            const fromIndex = prev.findIndex((tab) => tab.tabKey === fromKey);
            const toIndex = prev.findIndex((tab) => tab.tabKey === toKey);

            if (fromIndex === -1 || toIndex === -1) {
                return prev;
            }

            const next = [...prev];
            const [moved] = next.splice(fromIndex, 1);
            next.splice(toIndex, 0, moved);

            return next;
        });
    }, [setTabs]);

    const value = useMemo(
        () => ({
            tabs,
            activeTabKey,
            cacheVersion,
            openTab,
            ensureTab,
            ensureTabExists,
            closeTab,
            closeOtherTabs,
            closeAllTabs,
            closeTabsToRight,
            closeTabsToLeft,
            switchTab,
            reorderTabs,
            setActiveTabKey,
            registerActivePage,
            getPageCache,
        }),
        [
            tabs,
            activeTabKey,
            cacheVersion,
            openTab,
            ensureTab,
            ensureTabExists,
            closeTab,
            closeOtherTabs,
            closeAllTabs,
            closeTabsToRight,
            closeTabsToLeft,
            switchTab,
            reorderTabs,
            setActiveTabKey,
            registerActivePage,
            getPageCache,
        ],
    );

    return (
        <WorkspaceTabsContext.Provider value={value}>
            {children}
        </WorkspaceTabsContext.Provider>
    );
}

/** Igual a {@link useWorkspaceTabs}, mas devolve null fora do workspace (ex.: páginas próprias, testes). */
export function useOptionalWorkspaceTabs() {
    return useContext(WorkspaceTabsContext);
}

export function useWorkspaceTabs() {
    const ctx = useContext(WorkspaceTabsContext);
    if (!ctx) {
        throw new Error('useWorkspaceTabs must be used within WorkspaceTabsProvider');
    }

    return ctx;
}
