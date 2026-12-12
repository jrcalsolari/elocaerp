import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import FormAlert from '@/Components/Form/FormAlert';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import { ListModalOverlay } from '@/Components/ListModalOverlay';
import ReportHubDiscoverBar from '@/Pages/Platform/ReportHub/Partials/ReportHubDiscoverBar';
import ReportHubTabContent, { hubTabs } from '@/Pages/Platform/ReportHub/Partials/ReportHubTabContent';
import ReportViewerPanel from '@/Pages/Platform/ReportHub/Partials/ReportViewerPanel';
import { modalRecordReady, reloadModalProps, useWorkspaceModal } from '@/hooks/useWorkspaceModal';
import {
    loadReportFavorites,
    loadReportLastFilters,
    pushReportRecent,
    toggleReportFavorite,
} from '@/utils/reportHubStorage';
import { Head, router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';

const ACTIVE_TAB_KEY = 'reportHub.activeTab';

function readStoredTab(fallback) {
    try {
        return localStorage.getItem(ACTIVE_TAB_KEY) || fallback;
    } catch {
        return fallback;
    }
}

export default function Index({
    hubs,
    hubReports = {},
    initialHub = null,
    initialReportId = null,
    modalProps = null,
}) {
    const defaultTab = initialHub && hubs?.includes(initialHub) ? initialHub : (hubs?.[0] ?? 'cadastros');
    const [activeTab, setActiveTab] = useState(() => readStoredTab(defaultTab));
    const [search, setSearch] = useState('');
    const [favorites, setFavorites] = useState(() => loadReportFavorites());
    const searchInputRef = useRef(null);
    const { modal, openModal, closeModal } = useWorkspaceModal();

    useEffect(() => {
        if (initialHub && hubs?.includes(initialHub)) {
            setActiveTab(initialHub);
        }
    }, [initialHub, hubs]);

    useEffect(() => {
        if (typeof window === 'undefined' || !window.location.search) {
            return;
        }

        const next = `${window.location.pathname}${window.location.hash || ''}`;
        window.history.replaceState(window.history.state, '', next);
    }, []);

    useEffect(() => {
        try {
            localStorage.setItem(ACTIVE_TAB_KEY, activeTab);
        } catch {
            // ignore storage errors
        }
    }, [activeTab]);

    const tabs = useMemo(
        () => hubTabs.filter((tab) => (hubs ?? []).includes(tab.id)),
        [hubs],
    );

    const globalGroups = useMemo(() => {
        const query = search.trim().toLowerCase();
        if (!query) {
            return null;
        }

        const groups = {};
        Object.entries(hubReports ?? {}).forEach(([hubKey, reports]) => {
            const matched = (reports ?? []).filter((report) =>
                report.label.toLowerCase().includes(query)
                || (report.description ?? '').toLowerCase().includes(query),
            );
            if (matched.length > 0) {
                groups[hubKey] = matched;
            }
        });

        return groups;
    }, [hubReports, search]);

    const filteredReports = useMemo(() => {
        if (search.trim()) {
            return globalGroups?.[activeTab] ?? [];
        }

        const reports = hubReports?.[activeTab] ?? [];
        const favoriteIds = new Set(favorites.map((f) => f.id));
        const favorited = reports.filter((r) => favoriteIds.has(r.id) && !r.routeName);
        const rest = reports.filter((r) => !favoriteIds.has(r.id) || r.routeName);

        return [...favorited, ...rest];
    }, [activeTab, favorites, globalGroups, hubReports, search]);

    const reportProps = modal?.type === 'report'
        && modalProps
        && !modalProps.error
        && modalRecordReady(modal, modalProps, 'record')
        ? modalProps
        : null;

    const reportLoadError = modal?.type === 'report' && modalProps?.error ? modalProps.error : null;
    const reportLoading = modal?.type === 'report' && !reportProps && !reportLoadError;

    const openReport = (reportId, label) => {
        pushReportRecent(reportId, label);
        openModal('report', reportId);

        const lastFilters = loadReportLastFilters(reportId) ?? {};

        reloadModalProps({
            _modal: 'report',
            _record: reportId,
            ...lastFilters,
        }, ['modalProps']);
    };

    useEffect(() => {
        if (!initialReportId || typeof initialReportId !== 'string') {
            return;
        }

        const allReports = Object.values(hubReports ?? {}).flat();
        const match = allReports.find((r) => r.id === initialReportId);
        openReport(initialReportId, match?.label);
    }, [initialReportId]);

    const modalTitle = reportProps?.hubLabel && reportProps?.report?.label
        ? `${reportProps.hubLabel} · ${reportProps.report.label}`
        : (reportProps?.report?.label ?? 'Relatório');

    return (
        <>
            <Head title="Hub Relatórios" />
            <AppShell>
                <div className="space-y-4">
                    <ReportHubDiscoverBar
                        search={search}
                        onSearchChange={setSearch}
                        searchInputRef={searchInputRef}
                        onOpenRecent={(reportId) => {
                            const all = Object.values(hubReports ?? {}).flat();
                            const match = all.find((r) => r.id === reportId);
                            if (match?.routeName) {
                                router.visit(route(match.routeName));
                                return;
                            }
                            openReport(reportId, match?.label);
                        }}
                    />

                    <ModuleTabsShell
                        tabs={tabs}
                        activeTab={activeTab}
                        onTabChange={(tabId) => {
                            setActiveTab(tabId);
                        }}
                    >
                        <ReportHubTabContent
                            hub={activeTab}
                            reports={filteredReports}
                            globalSearch={search}
                            globalGroups={globalGroups}
                            favorites={favorites}
                            onToggleFavorite={(id, label) => setFavorites(toggleReportFavorite(id, label))}
                            onOpenReport={(reportId) => {
                                const report = filteredReports.find((r) => r.id === reportId);
                                openReport(reportId, report?.label);
                            }}
                        />
                    </ModuleTabsShell>
                </div>
                <SpecListAssistant
                    route="platform.report-hub.index"
                    entityType="report"
                    title="Assistente de relatórios"
                    subtitle="Diga o que quer saber; eu acho e abro o relatório certo"
                    suggestions={['Qual relatório mostra a inadimplência por cliente?', 'Quero ver o estoque parado', 'Relatório de comissão dos vendedores']}
                    emptyHint="Descreva a pergunta de negócio; eu indico o relatório e abro com um clique."
                    onOpenRecord={(reportId) => {
                        const match = Object.values(hubReports ?? {}).flat().find((report) => report.id === reportId);
                        openReport(reportId, match?.label);
                    }}
                />
            </AppShell>

            <ListModalOverlay
                modal={reportLoading || reportProps ? modal : null}
                when="report"
                modalProps={reportProps}
                title={modalTitle}
                recordKey="record"
                size="fullscreen"
                mainClassName="flex min-h-0 flex-col !overflow-hidden"
                onClose={closeModal}
            >
                {(props) => (
                    <ReportViewerPanel
                        key={props.record?.id}
                        report={props.report}
                        filters={props.filters}
                        reportId={props.record?.id}
                        hubLabel={props.hubLabel}
                        tqlSchema={props.tqlSchema}
                        fieldLabels={props.fieldLabels}
                        filterPresetKey={props.filterPresetKey}
                        searchFilterKey={props.searchFilterKey ?? null}
                        searchPlaceholder={props.searchPlaceholder ?? 'Buscar...'}
                        pdfMaxColumns={props.pdfMaxColumns ?? 8}
                        filterKind={props.filterKind ?? 'none'}
                    />
                )}
            </ListModalOverlay>

            {reportLoadError ? (
                <ListModalOverlay
                    modal={modal}
                    when="report"
                    modalProps={{ record: { id: modal.recordId } }}
                    title="Relatório indisponível"
                    recordKey="record"
                    size="fullscreen"
                    onClose={closeModal}
                >
                    {() => (
                        <div className="p-6">
                            <FormAlert tone="warning">{reportLoadError}</FormAlert>
                        </div>
                    )}
                </ListModalOverlay>
            ) : null}
        </>
    );
}
