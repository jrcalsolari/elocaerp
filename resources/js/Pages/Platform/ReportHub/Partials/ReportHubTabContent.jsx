import EmptyState from '@/Components/EmptyState';
import ReportCatalogCard from '@/Components/ReportCatalogCard';
import { reportHubIcon } from '@/config/reportHubIcons';
import { hubLabels, hubTabs } from '@/Pages/Platform/ReportHub/Partials/reportHubConfig';

export { hubLabels, hubTabs };

const FEATURED_BY_HUB = {
    financeiro: ['financeiro.contas_receber', 'financeiro.contas_pagar', 'financeiro.extrato'],
    vendas: ['vendas.vendas', 'vendas.orcamentos', 'vendas.pdv'],
    contratos: ['contratos.locacoes_clientes', 'contratos.envios', 'contratos.faturamento'],
};

function resolveReportHref(report) {
    if (!report?.routeName) {
        return null;
    }

    try {
        return route(report.routeName);
    } catch {
        return null;
    }
}

function splitReports(reports) {
    const tabular = [];
    const analytic = [];

    reports.forEach((report) => {
        if (report.routeName) {
            analytic.push(report);
        } else {
            tabular.push(report);
        }
    });

    return { tabular, analytic };
}

export default function ReportHubTabContent({
    hub,
    reports = [],
    globalSearch = '',
    globalGroups = null,
    onOpenReport,
    onToggleFavorite,
    favorites = [],
}) {
    const isGlobal = Boolean(globalSearch.trim() && globalGroups);

    if (isGlobal) {
        const groupEntries = Object.entries(globalGroups);

        if (groupEntries.length === 0) {
            return (
                <EmptyState
                    icon="magnifying-glass"
                    title="Nenhum resultado"
                    message="Nenhum relatório corresponde à busca. Tente outro termo."
                />
            );
        }

        return (
            <div className="space-y-6">
                {groupEntries.map(([hubKey, hubReports]) => (
                    <section key={hubKey}>
                        <h2 className="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">
                            {hubLabels[hubKey] ?? hubKey}
                            <span className="ml-2 font-normal text-slate-400">({hubReports.length})</span>
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {hubReports.map((report) => (
                                <ReportCatalogCard
                                    key={report.id}
                                    title={report.label}
                                    description={report.description}
                                    icon={report.icon ?? reportHubIcon(report.id, hubKey)}
                                    href={resolveReportHref(report)}
                                    onOpen={report.routeName ? undefined : () => onOpenReport?.(report.id)}
                                    variant={report.routeName ? 'analytic' : 'tabular'}
                                    favorited={favorites.some((f) => f.id === report.id)}
                                    onToggleFavorite={() => onToggleFavorite?.(report.id, report.label)}
                                />
                            ))}
                        </div>
                    </section>
                ))}
            </div>
        );
    }

    const { tabular, analytic } = splitReports(reports);
    const featuredIds = FEATURED_BY_HUB[hub] ?? [];

    if (reports.length === 0) {
        return (
            <EmptyState
                icon="chart-pie"
                title="Nenhum relatório"
                message="Não há relatórios configurados nesta área."
            />
        );
    }

    return (
        <div className="space-y-6">
            {tabular.length > 0 && (
                <section>
                    <h2 className="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Relatórios</h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {tabular.map((report) => (
                            <ReportCatalogCard
                                key={report.id}
                                title={report.label}
                                description={report.description}
                                icon={report.icon ?? reportHubIcon(report.id, hub)}
                                onOpen={() => onOpenReport?.(report.id)}
                                variant="tabular"
                                favorited={favorites.some((f) => f.id === report.id)}
                                onToggleFavorite={() => onToggleFavorite?.(report.id, report.label)}
                            />
                        ))}
                    </div>
                </section>
            )}

            {analytic.length > 0 && (
                <section>
                    <h2 className="mb-3 text-sm font-semibold text-slate-700 dark:text-slate-300">Análises</h2>
                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {analytic.map((report) => (
                            <ReportCatalogCard
                                key={report.id}
                                title={report.label}
                                description={report.description}
                                icon={report.icon ?? reportHubIcon(report.id, hub)}
                                href={resolveReportHref(report)}
                                variant="analytic"
                            />
                        ))}
                    </div>
                </section>
            )}

            {tabular.length === 0 && analytic.length === 0 && featuredIds.length > 0 && (
                <p className="text-sm text-slate-500">
                    Sugestões:
                    {' '}
                    {featuredIds.join(', ')}
                </p>
            )}
        </div>
    );
}
