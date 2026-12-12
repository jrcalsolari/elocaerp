import CockpitBentoGrid from '@/Components/Cockpit/CockpitBentoGrid';
import CockpitChartPanel from '@/Components/Cockpit/CockpitChartPanel';
import CockpitOverview from '@/Components/Cockpit/CockpitOverview';
import CockpitPriorityStrip from '@/Components/Cockpit/CockpitPriorityStrip';
import CockpitSection from '@/Components/Cockpit/CockpitSection';
import CockpitSkeleton from '@/Components/Cockpit/CockpitSkeleton';
import { composeTabBoard } from '@/config/cockpitTabBoard';
import {
    enrichWidgets,
    resolveSections,
    widgetsForSection,
} from '@/config/cockpitTabLayouts';
import { useMemo, useState } from 'react';

function ChartsGrid({ charts = [] }) {
    if (!charts.length) {
        return null;
    }

    const hasWide = charts.some((chart) => chart.colSpan === 2);
    const gridClass = charts.length >= 6 || hasWide
        ? 'grid gap-4 sm:grid-cols-2 xl:grid-cols-3'
        : 'grid gap-4 lg:grid-cols-2';

    return (
        <div className={gridClass}>
            {charts.map((chart) => (
                <CockpitChartPanel key={chart.id} chart={chart} />
            ))}
        </div>
    );
}

export default function CockpitTabPanel({
    payload,
    tabId,
    loading = false,
    onWidgetClick,
    onOpenModule,
}) {
    const effectiveTabId = payload?.tabId ?? tabId ?? 'geral';
    const [chartsExpanded, setChartsExpanded] = useState(false);
    const composedBoard = useMemo(
        () => (effectiveTabId === 'geral' ? null : composeTabBoard(payload)),
        [effectiveTabId, payload],
    );

    if (loading) {
        return <CockpitSkeleton />;
    }

    const widgets = enrichWidgets(payload?.widgets ?? [], effectiveTabId);
    const charts = payload?.charts ?? [];
    const sections = resolveSections(payload, effectiveTabId);

    const inlineCharts = charts.filter((chart) => chart.placement === 'inline');
    const footerCharts = charts.filter((chart) => chart.placement !== 'inline');
    const hasFooterCharts = footerCharts.length > 0;

    const overview = effectiveTabId === 'geral' ? payload?.overview : composedBoard;
    const showOverview = (overview?.modules?.length ?? 0) > 0 || (overview?.kpis?.length ?? 0) > 0;

    return (
        <div className="space-y-5 transition-opacity duration-300" data-tour="tour-cockpit-widgets">
            {showOverview ? (
                <CockpitOverview
                    overview={overview}
                    onOpenModule={onOpenModule}
                    onWidgetClick={onWidgetClick}
                />
            ) : null}

            {effectiveTabId === 'geral' && !showOverview ? (
                <CockpitPriorityStrip widgets={widgets} onWidgetClick={onWidgetClick} />
            ) : null}

            {!showOverview && sections.map((section) => {
                const sectionWidgets = widgetsForSection(widgets, section);

                if (!sectionWidgets.length) {
                    return null;
                }

                return (
                    <CockpitSection key={section.id}>
                        <CockpitBentoGrid
                            widgets={sectionWidgets}
                            section={section}
                            onWidgetClick={onWidgetClick}
                        />
                    </CockpitSection>
                );
            })}

            {!showOverview && inlineCharts.length > 0 && <ChartsGrid charts={inlineCharts} />}

            {hasFooterCharts && showOverview ? (
                <div className="space-y-3">
                    <div className="flex items-center justify-end">
                        <button
                            type="button"
                            onClick={() => setChartsExpanded((open) => !open)}
                            className="text-xs font-semibold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-slate-200"
                        >
                            {chartsExpanded ? 'Ocultar gráficos analíticos' : `Ver gráficos analíticos (${footerCharts.length})`}
                        </button>
                    </div>
                    {chartsExpanded ? <ChartsGrid charts={footerCharts} /> : null}
                </div>
            ) : (
                hasFooterCharts ? <ChartsGrid charts={footerCharts} /> : null
            )}
        </div>
    );
}
