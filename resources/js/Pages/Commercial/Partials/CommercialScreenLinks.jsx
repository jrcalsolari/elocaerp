import StockScreenLink from '@/Pages/Stock/Partials/StockScreenLink';

const links = [
    { route: 'commercial.quotations.index', icon: 'file-invoice', label: 'Orçamentos' },
    { route: 'commercial.rentals.index', icon: 'file-signature', label: 'Locações' },
    { route: 'operation.sales.index', icon: 'cash-register', label: 'Vendas' },
    { route: 'operation.returns.index', icon: 'rotate-left', label: 'Devoluções' },
];

/**
 * Atalhos para as telas irmãs como itens do menu "Mais ações" da listagem (seção "Ir para").
 */
export function commercialScreenItems(current) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => ({ key: link.route, route: link.route, icon: link.icon, label: link.label, section: 'Ir para' }));
}

export default function CommercialScreenLinks({ current }) {
    return links
        .filter((link) => link.route !== current)
        .map((link) => (
            <StockScreenLink key={link.route} href={route(link.route)} icon={link.icon}>
                {link.label}
            </StockScreenLink>
        ));
}
