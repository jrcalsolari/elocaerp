import ContextSummaryPanel from '@/Components/Form/ContextSummaryPanel';
import { formatQty } from '@/utils/quantity';

const conditionLabels = {
    good: 'Bom',
    damaged: 'Danificado',
    missing: 'Ausente',
};

const PREVIEW_LIMIT = 8;

export default function RentalReturnSummaryPanel({ rental = null, items = [] }) {
    const lines = items.slice(0, PREVIEW_LIMIT).map((item) => ({
        name: item.product_name || 'Item',
        amount: `${formatQty(item.quantity)} · ${conditionLabels[item.condition] ?? 'Bom'}`,
    }));

    if (items.length > PREVIEW_LIMIT) {
        lines.push({
            name: `+ ${items.length - PREVIEW_LIMIT} item(ns)`,
            amount: '',
        });
    }

    return (
        <ContextSummaryPanel
            title="Devolução"
            primaryLabel={rental?.customer?.name ?? 'Selecione a locação'}
            secondaryLabel={rental?.number ? `Locação ${rental.number}` : null}
            meta={items.length > 0 ? `${items.length} item(ns) neste retorno` : 'Nenhum item neste retorno'}
            lines={lines}
            emptyLinesMessage="Os itens em posse entram aqui depois da seleção."
            totalLabel="Quantidade"
            totalValue={formatQty(items.reduce((sum, item) => sum + Number(item.quantity || 0), 0))}
            money={false}
        />
    );
}
