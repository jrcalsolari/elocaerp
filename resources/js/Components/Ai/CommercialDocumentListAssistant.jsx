import ScreenListAssistant from '@/Components/Ai/ScreenListAssistant';

const TITLES = {
    'commercial.rentals.index': { title: 'Assistente de locações', subtitle: 'Analisar contratos de locação' },
    'commercial.quotations.index': { title: 'Assistente de orçamentos', subtitle: 'Analisar orçamentos' },
    'operation.sales.index': { title: 'Assistente de vendas', subtitle: 'Analisar vendas' },
    'operation.service-orders.index': { title: 'Assistente de ordens de serviço', subtitle: 'Analisar ordens de serviço' },
    'operation.purchases.index': { title: 'Assistente de compras', subtitle: 'Analisar pedidos de compra' },
    'operation.purchase-quotes.index': { title: 'Assistente de cotações de compra', subtitle: 'Analisar cotações de compra' },
    'operation.tickets.index': { title: 'Assistente de chamados', subtitle: 'Analisar chamados' },
    'operation.tickets.show': { title: 'Assistente do chamado', subtitle: 'Analisar este chamado' },
    'operation.shipments.index': { title: 'Assistente de envios', subtitle: 'Analisar envios' },
    'operation.rental-returns.index': { title: 'Assistente de retornos', subtitle: 'Analisar retornos de locação' },
    'operation.returns.index': { title: 'Assistente de devoluções', subtitle: 'Analisar devoluções de venda' },
    'operation.inspections.index': { title: 'Assistente de vistorias', subtitle: 'Analisar vistorias' },
    'operation.commitments.index': { title: 'Assistente de reservas', subtitle: 'Analisar reservas e compromissos' },
};

/**
 * Copiloto das telas de documentos (comerciais, compras, chamados e logística).
 * O documento aberto no modal vai como `record`, para as ferramentas analisarem o registro.
 */
export default function CommercialDocumentListAssistant({ route, search = '', tql = '', recordId = null }) {
    const meta = TITLES[route] ?? { title: 'Assistente comercial', subtitle: 'Analisar documentos comerciais' };

    return (
        <ScreenListAssistant
            context={{ route, search, tql }}
            record={recordId ? { entity_type: 'commercial_document', id: recordId } : null}
            title={meta.title}
            subtitle={meta.subtitle}
            tooltip={meta.title}
            emptyHint="Pergunte sobre a carteira ou comece por uma ferramenta pronta: riscos, dinheiro parado, investigações e simulações."
        />
    );
}
