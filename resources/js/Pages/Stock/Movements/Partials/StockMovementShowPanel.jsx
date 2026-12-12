import RecordShowPanel from '@/Components/RecordShowPanel';
import SecondaryButton from '@/Components/SecondaryButton';
import { stockMovementTrackLabels, stockMovementTypeLabels } from '@/config/constants';
import { formatDateTime } from '@/utils/datetime';
import { openStockMovementReference } from '@/utils/stockMovementReference';

function formatQty(value) {
    if (value == null || Number.isNaN(Number(value))) {
        return '—';
    }

    return Number(value).toLocaleString('pt-BR');
}

function assetLabel(asset) {
    if (!asset) {
        return '—';
    }

    return [asset.serial_number, asset.asset_tag].filter(Boolean).join(' · ') || '—';
}

function warehouseLabel(warehouse) {
    if (!warehouse) {
        return '—';
    }

    const branch = warehouse.branch?.name;

    return branch ? `${warehouse.name} (${branch})` : warehouse.name;
}

export default function StockMovementShowPanel({ movement, onClose }) {
    if (!movement) {
        return null;
    }

    const referenceLink = movement.reference_link;
    const canOpenReference = Boolean(
        referenceLink?.document || (referenceLink?.route_name && referenceLink?.record_id),
    );

    const destination = movement.destinationWarehouse ?? movement.destination_warehouse;
    const quantity = Number(movement.quantity);
    const isOutbound = Number.isFinite(quantity) && quantity < 0;

    return (
        <div className="space-y-5">
            <RecordShowPanel
                title={movement.product?.name ?? 'Movimentação'}
                eyebrow={`Estoque · ${stockMovementTypeLabels[movement.type] ?? movement.type ?? 'Movimentação'}`}
                eyebrowIcon="warehouse"
                meta={[formatDateTime(movement.created_at), stockMovementTrackLabels[movement.track] ?? movement.track]}
                theme={isOutbound ? 'due_today' : 'open'}
                amount={formatQty(movement.quantity)}
                amountLabel="Quantidade"
                amountHint={`Saldo após: ${formatQty(movement.balance_after)}`}
                facts={[
                    { label: 'Depósito', icon: 'warehouse', value: warehouseLabel(movement.warehouse) },
                    destination && { label: 'Destino', icon: 'arrow-right', value: warehouseLabel(destination) },
                    { label: 'Bem', icon: 'tag', value: assetLabel(movement.asset) },
                    { label: 'Origem', icon: 'link', value: referenceLink?.label ?? '—' },
                ].filter(Boolean)}
                actions={[
                    canOpenReference && {
                        key: 'reference',
                        label: 'Ver origem',
                        icon: 'arrow-up-right-from-square',
                        onClick: () => openStockMovementReference(referenceLink),
                    },
                ]}
                sections={[
                    {
                        title: 'Detalhes',
                        icon: 'circle-info',
                        fields: [
                            { label: 'Data', icon: 'calendar', value: formatDateTime(movement.created_at) },
                            { label: 'Pool', icon: 'layer-group', value: stockMovementTrackLabels[movement.track] ?? movement.track },
                            { label: 'Tipo', icon: 'tag', value: stockMovementTypeLabels[movement.type] ?? movement.type },
                            { label: 'Produto', icon: 'box', value: movement.product?.name },
                            { label: 'Quantidade', icon: 'hashtag', value: formatQty(movement.quantity) },
                            { label: 'Saldo após', icon: 'scale-balanced', value: formatQty(movement.balance_after) },
                            movement.notes && { label: 'Observação', icon: 'note-sticky', value: movement.notes, span: 'full' },
                        ],
                    },
                ]}
            />
            {onClose && (
                <div className="flex justify-end border-t border-gray-100 pt-4 dark:border-gray-800">
                    <SecondaryButton type="button" onClick={onClose}>
                        Fechar
                    </SecondaryButton>
                </div>
            )}
        </div>
    );
}
