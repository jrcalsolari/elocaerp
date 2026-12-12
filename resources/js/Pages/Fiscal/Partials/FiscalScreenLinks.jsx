import StockScreenLink from '@/Pages/Stock/Partials/StockScreenLink';

const links = [
    { route: 'fiscal.documents.index', icon: 'file-lines', label: 'Notas' },
    { route: 'fiscal.billing.index', icon: 'receipt', label: 'Faturamento' },
    { route: 'fiscal.contracts.index', icon: 'file-contract', label: 'Contratos' },
    { route: 'fiscal.reports.withholdings', icon: 'percent', label: 'Retenções' },
    { route: 'fiscal.simulator.index', icon: 'calculator', label: 'Simulador' },
];

/**
 * Atalhos para as telas irmãs como itens do menu "Mais ações" da listagem (seção "Ir para").
 */
export function fiscalScreenItems(current) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => ({ key: link.route, route: link.route, icon: link.icon, label: link.label, section: 'Ir para' }));
}

export default function FiscalScreenLinks({ current }) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => (
            <StockScreenLink key={link.route} href={route(link.route)} icon={link.icon}>
                {link.label}
            </StockScreenLink>
        ));
}
