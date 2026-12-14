import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const TITLES = {
    'commercial.rentals.index': { title: 'Assistente de locações', subtitle: 'Consultar e operar contratos de locação' },
    'commercial.quotations.index': { title: 'Assistente de orçamentos', subtitle: 'Consultar e operar orçamentos' },
    'operation.sales.index': { title: 'Assistente de vendas', subtitle: 'Consultar e operar vendas' },
    'operation.service-orders.index': { title: 'Assistente de ordens de serviço', subtitle: 'Consultar e operar ordens de serviço' },
    'operation.purchases.index': { title: 'Assistente de compras', subtitle: 'Consultar e operar pedidos de compra' },
    'operation.purchase-quotes.index': { title: 'Assistente de cotações de compra', subtitle: 'Consultar e operar cotações de compra' },
    'operation.tickets.index': { title: 'Assistente de chamados', subtitle: 'Consultar e operar chamados' },
    'operation.tickets.show': { title: 'Assistente do chamado', subtitle: 'Consultar e operar este chamado' },
    'operation.shipments.index': { title: 'Assistente de envios', subtitle: 'Consultar e operar envios' },
    'operation.rental-returns.index': { title: 'Assistente de retornos', subtitle: 'Consultar e operar retornos de locação' },
    'operation.returns.index': { title: 'Assistente de devoluções', subtitle: 'Consultar e operar devoluções de venda' },
    'operation.inspections.index': { title: 'Assistente de vistorias', subtitle: 'Consultar e operar vistorias' },
    'operation.commitments.index': { title: 'Assistente de reservas', subtitle: 'Consultar e operar reservas e compromissos' },
};

/**
 * Copiloto das telas de documentos (comerciais, compras, chamados e logística).
 * O documento aberto no modal vai como `record`, para as ferramentas analisarem o registro.
 */
export default function CommercialDocumentListAssistant({ route, search = '', tql = '', recordId = null }) {
    const meta = TITLES[route] ?? { title: 'Assistente comercial', subtitle: 'Consultar e operar documentos comerciais' };

    return (
        <ScreenListAssistant
            context={{ route, search, tql }}
            record={recordId ? { entity_type: 'commercial_document', id: recordId } : null}
            title={meta.title}
            subtitle={meta.subtitle}
            tooltip={meta.title}
            emptyHint="Pergunte sobre a carteira ou peça uma ação (criar, mudar situação, faturar, converter, cancelar) — você confirma antes de gravar."
        />
    );
}
