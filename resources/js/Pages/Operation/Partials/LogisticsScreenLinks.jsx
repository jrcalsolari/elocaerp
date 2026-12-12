import { StockDashboardSide, StockKpiGrid } from '@/Pages/Stock/Partials/StockPositionLayout';
import StockScreenLink from '@/Pages/Stock/Partials/StockScreenLink';
import { nextKpiQuery } from '@/utils/kpiStatusFilter';
import { reloadListData } from '@/hooks/useWorkspaceModal';

const links = [
    { route: 'operation.commitments.index', icon: 'bookmark', label: 'Reservas' },
    { route: 'operation.shipments.index', icon: 'truck', label: 'Envios' },
    { route: 'operation.rental-returns.index', icon: 'rotate-left', label: 'Retornos' },
    { route: 'operation.inspections.index', icon: 'clipboard-check', label: 'Vistorias' },
];

export function logisticsDashboardTop(dashboard, { filters = {}, listOnly = [] } = {}) {
    if (!dashboard?.kpis?.length) {
        return null;
    }

    const selectKpi = (kpi) => {
        if (!kpi?.filter || !listOnly.length) {
            return;
        }

        reloadListData(nextKpiQuery(filters, kpi, dashboard.kpis), listOnly);
    };

    return (
        <div className="mb-4">
            <StockKpiGrid kpis={dashboard.kpis} activeQuery={filters} onSelect={selectKpi} />
        </div>
    );
}

export function logisticsDashboardAside(dashboard, className = 'w-full') {
    if (!dashboard?.charts?.length) {
        return null;
    }

    return <StockDashboardSide dashboard={dashboard} className={className} />;
}

/**
 * Atalhos para as telas irmãs como itens do menu "Mais ações" da listagem (seção "Ir para").
 */
export function logisticsScreenItems(current) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => ({ key: link.route, route: link.route, icon: link.icon, label: link.label, section: 'Ir para' }));
}

export default function LogisticsScreenLinks({ current }) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => (
            <StockScreenLink key={link.route} href={route(link.route)} icon={link.icon}>
                {link.label}
            </StockScreenLink>
        ));
}
