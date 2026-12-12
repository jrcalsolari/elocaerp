import CockpitVoiceOverlay from '@/Components/Ai/CockpitVoiceOverlay';
import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';
import AppShell from '@/Layouts/AppShell';
import CockpitDrilldownModal from '@/Components/Cockpit/CockpitDrilldownModal';
import { CockpitOverviewHeader } from '@/Components/Cockpit/CockpitOverview';
import { cockpitTabSubtitles } from '@/config/cockpitTabBoard';
import { cockpitTabs, findCockpitTab } from '@/config/cockpitTabs';
import CockpitTabNav from '@/Components/Cockpit/CockpitTabNav';
import CockpitTabPanel from '@/Components/Cockpit/CockpitTabPanel';
import CockpitSkeleton from '@/Components/Cockpit/CockpitSkeleton';
import {
    clearQueuedGiaIntro,
    COCKPIT_VOICE_REQUEST_EVENT,
    consumeQueuedCockpitVoice,
    GIA_INTRO_QUEUED_EVENT,
    hasQueuedGiaIntro,
} from '@/config/cockpitVoice';
import { giaIntroTourSteps } from '@/tours/giaIntroTour';
import { startTour } from '@/tours/engine';
import { unlockMicrophoneAudio } from '@/utils/microphoneAudio';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { useRealtime } from '@/contexts/RealtimeContext';
import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

function formatLoadedAt(value) {
    if (!value) {
        return null;
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return null;
    }

    return date.toLocaleString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function mergeWidgets(existing = [], incoming = []) {
    if (!incoming.length) {
        return existing;
    }

    const map = new Map(existing.map((widget) => [widget.key, widget]));
    incoming.forEach((widget) => {
        map.set(widget.key, { ...map.get(widget.key), ...widget });
    });

    return Array.from(map.values());
}

/** Copiloto em texto do Cockpit (a GIA por voz segue no overlay próprio). */
const COCKPIT_TEXT_COPILOT_CONTEXT = { route: 'cockpit.index', surface: 'text' };

export default function Index({
    tabs: serverTabs = [],
    tabPayload: initialTabPayload,
    cockpitVoiceWelcome = false,
}) {
    const { drilldown: pageDrilldown, onboarding, cockpitVoiceAgentName } = usePage().props;
    const onboardingBlocksCockpitExtras = Boolean(onboarding?.showWizard || onboarding?.showPendingNotice);
    const tabDefinitions = serverTabs.length ? serverTabs : cockpitTabs;
    const [activeTab, setActiveTab] = useState('geral');
    const [period, setPeriod] = useState(initialTabPayload?.overview?.period ?? '30d');
    const [tabCache, setTabCache] = useState(() => {
        if (!initialTabPayload?.tabId) {
            return {};
        }

        return {
            [initialTabPayload.tabId]: initialTabPayload,
        };
    });
    const [loadingTab, setLoadingTab] = useState(null);
    const [drilldownOpen, setDrilldownOpen] = useState(false);
    const [drilldownLoading, setDrilldownLoading] = useState(false);
    const [voiceOpen, setVoiceOpen] = useState(false);
    const [voiceAutoWelcome, setVoiceAutoWelcome] = useState(false);
    const { connected, enabled } = useRealtime();

    const currentPayload = tabCache[activeTab] ?? null;

    const shellTabs = useMemo(
        () => tabDefinitions.map((tab) => ({
            id: tab.id,
            label: tab.label,
            icon: tab.icon,
        })),
        [tabDefinitions],
    );

    const loadTab = useCallback((tabId, force = false, nextPeriod = period) => {
        const cached = tabCache[tabId];
        const periodMatches = tabId !== 'geral' || cached?.overview?.period === nextPeriod;

        if (!force && cached && periodMatches) {
            return;
        }

        setLoadingTab(tabId);
        router.get(route('cockpit.tabs.show', tabId), tabId === 'geral' ? { period: nextPeriod } : {}, {
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            only: ['tabPayload'],
            showProgress: false,
            onFinish: () => setLoadingTab(null),
        });
    }, [tabCache, period]);

    const handleTabChange = useCallback((tabId) => {
        if (tabId === activeTab) {
            return;
        }

        setActiveTab(tabId);
        loadTab(tabId);
    }, [activeTab, loadTab]);

    const handleRefreshTab = useCallback(() => {
        setTabCache((prev) => {
            const next = { ...prev };
            delete next[activeTab];
            return next;
        });
        loadTab(activeTab, true);
    }, [activeTab, loadTab]);

    const handlePeriodChange = useCallback((nextPeriod) => {
        if (nextPeriod === period) {
            return;
        }

        setPeriod(nextPeriod);
        setActiveTab('geral');
        setTabCache((prev) => {
            const next = { ...prev };
            delete next.geral;
            return next;
        });
        setLoadingTab('geral');
        router.get(route('cockpit.tabs.show', 'geral'), { period: nextPeriod }, {
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            only: ['tabPayload'],
            showProgress: false,
            onFinish: () => setLoadingTab(null),
        });
    }, [period]);

    const handleWidgetClick = useCallback((widget) => {
        if (!widget.drilldownScope) {
            return;
        }

        setDrilldownOpen(true);
        setDrilldownLoading(true);

        router.get(route('cockpit.drilldown', widget.drilldownScope), widget.drilldownParams ?? {}, {
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            only: ['drilldown'],
            showProgress: false,
            onFinish: () => setDrilldownLoading(false),
        });
    }, []);

    const handleMetricsUpdate = useCallback((payload) => {
        const tabId = payload?.tabId;
        if (!tabId) {
            return;
        }

        setTabCache((prev) => {
            const current = prev[tabId];
            if (!current) {
                return prev;
            }

            return {
                ...prev,
                [tabId]: {
                    ...current,
                    widgets: mergeWidgets(current.widgets, payload.widgets ?? []),
                    charts: payload.charts?.length ? payload.charts : current.charts,
                    loadedAt: payload.updated_at ?? current.loadedAt,
                },
            };
        });
    }, []);

    useTenantChannel('cockpit', '.cockpit.metrics.updated', handleMetricsUpdate);

    useEffect(() => {
        if (onboardingBlocksCockpitExtras) {
            return;
        }

        if (cockpitVoiceWelcome) {
            setVoiceAutoWelcome(true);
            setVoiceOpen(true);
        }
    }, [cockpitVoiceWelcome, onboardingBlocksCockpitExtras]);

    const giaIntroRefreshRequestedRef = useRef(false);
    const [giaIntroSignal, setGiaIntroSignal] = useState(0);

    useEffect(() => {
        const onIntroQueued = () => {
            giaIntroRefreshRequestedRef.current = false;
            setGiaIntroSignal((value) => value + 1);
        };

        window.addEventListener(GIA_INTRO_QUEUED_EVENT, onIntroQueued);

        return () => window.removeEventListener(GIA_INTRO_QUEUED_EVENT, onIntroQueued);
    }, []);

    useEffect(() => {
        if (!hasQueuedGiaIntro()) {
            return undefined;
        }

        if (onboardingBlocksCockpitExtras) {
            // A aba do Cockpit pode estar em cache com o onboarding antigo: recarrega só esse prop.
            if (!giaIntroRefreshRequestedRef.current) {
                giaIntroRefreshRequestedRef.current = true;
                router.reload({ only: ['onboarding'] });
            }

            return undefined;
        }

        clearQueuedGiaIntro();

        const openGiaWithGreeting = () => {
            window.removeEventListener('gestaohub:tour-closed', openGiaWithGreeting);
            unlockMicrophoneAudio();
            setVoiceAutoWelcome(true);
            setVoiceOpen(true);
        };

        const timer = window.setTimeout(() => {
            if (startTour(giaIntroTourSteps(cockpitVoiceAgentName ?? 'Gia'), { badge: 'Assistente de IA' })) {
                window.addEventListener('gestaohub:tour-closed', openGiaWithGreeting);
            } else {
                openGiaWithGreeting();
            }
        }, 400);

        return () => window.clearTimeout(timer);
    }, [cockpitVoiceAgentName, giaIntroSignal, onboardingBlocksCockpitExtras]);

    const applyVoiceRequest = useCallback(() => {
        if (onboardingBlocksCockpitExtras) {
            return;
        }

        const request = consumeQueuedCockpitVoice();

        if (!request) {
            return;
        }

        setVoiceAutoWelcome(Boolean(request.welcome));
        setVoiceOpen(true);
    }, [onboardingBlocksCockpitExtras]);

    useEffect(() => {
        if (onboardingBlocksCockpitExtras) {
            return undefined;
        }

        applyVoiceRequest();

        window.addEventListener(COCKPIT_VOICE_REQUEST_EVENT, applyVoiceRequest);

        return () => window.removeEventListener(COCKPIT_VOICE_REQUEST_EVENT, applyVoiceRequest);
    }, [applyVoiceRequest, onboardingBlocksCockpitExtras]);

    useEffect(() => {
        if (!initialTabPayload?.tabId) {
            return;
        }

        setTabCache((prev) => ({
            ...prev,
            [initialTabPayload.tabId]: initialTabPayload,
        }));
    }, [initialTabPayload]);

    return (
        <>
            <Head title="Cockpit" />
            <AppShell>
                <div className="space-y-4">
                    <CockpitOverviewHeader
                        title={activeTab === 'geral' ? 'Cockpit' : findCockpitTab(activeTab).label}
                        subtitle={cockpitTabSubtitles[activeTab]}
                        monthLabel={currentPayload?.overview?.monthLabel}
                        period={period}
                        showPeriod={activeTab === 'geral'}
                        onPeriodChange={handlePeriodChange}
                        onRefresh={handleRefreshTab}
                        refreshing={loadingTab === activeTab}
                        connected={connected}
                        enabled={enabled}
                        updatedLabel={formatLoadedAt(currentPayload?.loadedAt)}
                    />

                    <CockpitTabNav
                        tabs={shellTabs}
                        activeTab={activeTab}
                        onTabChange={handleTabChange}
                    />

                    <div className="relative">
                        {shellTabs.map((tab) => {
                            const payload = tabCache[tab.id];
                            const isActive = activeTab === tab.id;
                            const isLoading = loadingTab === tab.id && !payload;

                            if (!payload && !isActive) {
                                return null;
                            }

                            if (isLoading) {
                                return (
                                    <div key={tab.id} aria-hidden={!isActive}>
                                        <CockpitSkeleton />
                                    </div>
                                );
                            }

                            if (!payload) {
                                return null;
                            }

                            return (
                                <div
                                    key={tab.id}
                                    className={isActive ? '' : 'hidden'}
                                    aria-hidden={!isActive}
                                >
                                    <CockpitTabPanel
                                        payload={payload}
                                        tabId={tab.id}
                                        onWidgetClick={handleWidgetClick}
                                        onOpenModule={handleTabChange}
                                    />
                                </div>
                            );
                        })}
                    </div>
                </div>

                {drilldownOpen && (pageDrilldown || drilldownLoading) && (
                    <CockpitDrilldownModal
                        drilldown={pageDrilldown}
                        loading={drilldownLoading}
                        onClose={() => {
                            setDrilldownOpen(false);
                            setDrilldownLoading(false);
                        }}
                    />
                )}
                <ScreenListAssistant
                    context={COCKPIT_TEXT_COPILOT_CONTEXT}
                    title="Copiloto da visão geral"
                    subtitle="Analise a empresa toda"
                    tooltip="Copiloto da visão geral (Ctrl J)"
                    emptyHint="Use as ferramentas inteligentes para cruzar financeiro, comercial, fiscal, campo e estoque — só com os módulos que você pode ver."
                    suggestions={[
                        'O que precisa da minha atenção hoje?',
                        'Como está o caixa deste mês?',
                    ]}
                />
            </AppShell>

            <CockpitVoiceOverlay
                open={voiceOpen}
                autoWelcome={voiceAutoWelcome}
                onClose={() => {
                    setVoiceOpen(false);
                    setVoiceAutoWelcome(false);
                }}
            />
        </>
    );
}
