import { usePermission } from '@/hooks/usePermission';
import { ICONS } from '@/config/icons';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { router } from '@inertiajs/react';
import { openExport } from '@/utils/openExport';

const SELECTION_HINT = 'Selecione ao menos um título para executar esta ação.';
const GROUP_HINT = 'Selecione ao menos dois títulos para agrupar.';

/**
 * Itens do menu "Mais ações" de contas a receber/pagar (entram no menu único do ListPageHeader).
 *
 * @return {Array<import('@/Components/ListMoreActionsMenu').ListMoreAction>}
 */
export function useFinancialTitleMoreActionItems({
    direction = 'receivable',
    exportHref,
    onBulkSettle,
    onBulkReverse,
    onBulkCancel,
    onTransfer,
    onGroup,
    selectionCount = 0,
    selectedIds = [],
    selectionHasDocumentOrigin = false,
    originActionHint = 'Este título foi gerado por um documento comercial. Cancele ou estorne pelo documento de origem.',
}) {
    const idsParam = selectedIds.join(',');
    const { open: openPrintPreview } = usePrintPreview();
    const { can } = usePermission();
    const canReverseSettlements = can('financial.settlements.delete');
    const isPayable = direction === 'payable';

    const items = [
        {
            key: 'bulk-settle',
            icon: ICONS.apply,
            label: isPayable ? 'Confirmar pagamentos' : 'Confirmar recebimentos',
            minSelection: 1,
            disabledHint: SELECTION_HINT,
            onClick: onBulkSettle,
        },
        ...(canReverseSettlements
            ? [{
                key: 'bulk-reverse',
                icon: 'rotate-left',
                label: isPayable ? 'Cancelar confirmações' : 'Cancelar recebimentos',
                minSelection: 1,
                disabledHint: SELECTION_HINT,
                requiresManualSelection: true,
                onClick: onBulkReverse,
            }]
            : []),
        {
            key: 'transfer',
            icon: ICONS.transfer,
            label: 'Transferências entre contas',
            onClick: () => onTransfer?.(),
        },
        {
            key: 'import-ofx',
            icon: 'building-columns',
            label: 'Importar extrato',
            onClick: () => router.visit(route('platform.bank-reconciliation.index')),
        },
        {
            key: 'export',
            icon: ICONS.export,
            label: isPayable ? 'Exportar pagamentos' : 'Exportar recebimentos',
            onClick: () => exportHref && openExport(exportHref),
        },
        {
            key: 'boletos',
            icon: ICONS.boleto,
            label: 'Imprimir boletos',
            minSelection: 1,
            disabledHint: SELECTION_HINT,
            onClick: () => openPrintPreview(
                absoluteRoute('financial.boletos.index', { ids: idsParam, print: 1 }),
                'Boletos',
            ),
        },
        {
            key: 'carnes',
            icon: ICONS.carne,
            label: 'Imprimir carnês',
            minSelection: 1,
            disabledHint: SELECTION_HINT,
            onClick: () => openPrintPreview(
                absoluteRoute('financial.boletos.carnes', { ids: idsParam }),
                'Carnês',
            ),
        },
        {
            key: 'group',
            icon: ICONS.group,
            label: 'Agrupar',
            minSelection: 2,
            disabledHint: GROUP_HINT,
            onClick: () => onGroup?.(),
        },
        {
            key: 'bulk-cancel',
            icon: ICONS.delete,
            label: 'Cancelar títulos',
            minSelection: 1,
            disabledHint: SELECTION_HINT,
            requiresManualSelection: true,
            onClick: onBulkCancel,
        },
    ];

    return items.map((item) => {
        const disabledBySelection = item.minSelection != null && selectionCount < item.minSelection;
        const disabledByOrigin = item.requiresManualSelection && selectionHasDocumentOrigin;

        return {
            key: item.key,
            icon: item.icon,
            label: item.label,
            onClick: item.onClick,
            disabled: disabledBySelection || disabledByOrigin,
            hint: disabledByOrigin ? originActionHint : item.disabledHint,
        };
    });
}
