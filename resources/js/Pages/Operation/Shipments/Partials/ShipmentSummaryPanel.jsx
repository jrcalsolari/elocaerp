import ContextSummaryPanel from '@/Components/Form/ContextSummaryPanel';
import { formatQty } from '@/utils/quantity';

const PREVIEW_LIMIT = 8;

export default function ShipmentSummaryPanel({ rental = null, items = [] }) {
    const lines = items.slice(0, PREVIEW_LIMIT).map((item) => ({
        name: item.product_name || item.sku || 'Item',
        amount: formatQty(item.quantity),
    }));

    if (items.length > PREVIEW_LIMIT) {
        lines.push({
            name: `+ ${items.length - PREVIEW_LIMIT} item(ns)`,
            amount: '',
        });
    }

    return (
        <ContextSummaryPanel
            title="Romaneio"
            primaryLabel={rental?.customer_name ?? 'Selecione a locação'}
            secondaryLabel={rental?.number ? `Locação ${rental.number}` : null}
            meta={items.length > 0 ? `${items.length} item(ns) neste envio` : 'Nenhum item neste envio'}
            lines={lines}
            emptyLinesMessage="Os itens da locação entram aqui depois da seleção."
            totalLabel="Quantidade"
            totalValue={formatQty(items.reduce((sum, item) => sum + Number(item.quantity || 0), 0))}
            money={false}
        />
    );
}
