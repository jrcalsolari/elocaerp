import BulkActionsBar from '@/Components/BulkActionsBar';
import { useBulkSelection } from '@/hooks/useBulkSelection';
import { useCancelListActions } from '@/utils/listActions';
import { useMemo } from 'react';

export function useCancelListPage({
    rows = [],
    cancelRoute,
    bulkCancelRoute,
    destroyRoute,
    bulkDestroyRoute,
    entityLabel = 'registro',
    canCancelRow = (row) => row.status !== 'cancelled',
    canDeleteRow = () => true,
    getCancelConfirmOptions,
    onEdit,
    canEditRow = () => false,
    extraActions,
    menuActions,
    cancelRowLabel = 'Cancelar',
    bulkCancelLabel = 'Cancelar selecionados',
    bulkCancelPrompt = null,
    cancelPrompt = null,
}) {
    const selection = useBulkSelection(rows);

    const {
        confirmBulkCancel,
        confirmCancel,
        confirmBulkDelete,
        confirmDelete,
        buildActionsColumn,
    } = useCancelListActions({
        cancelRoute,
        bulkCancelRoute,
        destroyRoute,
        bulkDestroyRoute,
        entityLabel,
        onAfterCancel: () => selection.clear(),
        canCancelRow,
        canDeleteRow,
        getCancelConfirmOptions,
        onEdit,
        canEditRow,
        extraActions,
        menuActions,
        cancelRowLabel,
        bulkCancelPrompt,
        cancelPrompt,
    });

    const actionsColumn = useMemo(() => buildActionsColumn(), [buildActionsColumn]);

    const bulkActionsBar = (
        <BulkActionsBar
            count={selection.count}
            onDelete={() => {
                if (bulkDestroyRoute) {
                    confirmBulkDelete(selection.ids, selection.clear);
                    return;
                }

                confirmBulkCancel(selection.ids, selection.clear);
            }}
            onClear={selection.clear}
            deleteLabel={bulkDestroyRoute ? 'Excluir selecionados' : bulkCancelLabel}
        />
    );

    const tableSelectionProps = {
        selectable: Boolean(bulkCancelRoute || bulkDestroyRoute),
        selectedIds: selection.ids,
        onToggleRow: selection.toggle,
        onToggleAll: selection.toggleAll,
        isAllSelected: selection.isAllSelected,
        isIndeterminate: selection.isIndeterminate,
    };

    const cardActionsFor = (row) => {
        const extras = typeof extraActions === 'function' ? extraActions(row) : extraActions ?? [];
        const actions = extras.map((action) => ({ placement: 'inline', ...action }));

        if (onEdit && canEditRow(row)) {
            actions.push({
                key: 'edit',
                icon: 'pen',
                label: 'Editar',
                placement: 'inline',
                onClick: () => onEdit(row),
            });
        }

        if (destroyRoute && canDeleteRow(row)) {
            actions.push({
                key: 'delete',
                icon: 'trash',
                label: 'Excluir',
                placement: 'inline',
                tone: 'danger',
                onClick: () => confirmDelete(row.id),
            });
        }

        const overflow = typeof menuActions === 'function' ? menuActions(row) : menuActions ?? [];

        for (const action of overflow) {
            actions.push({ placement: 'menu', ...action });
        }

        if (cancelRoute && canCancelRow(row)) {
            actions.push({
                key: 'cancel',
                icon: 'ban',
                label: cancelRowLabel,
                placement: 'menu',
                tone: 'danger',
                onClick: () => confirmCancel(row.id, row),
            });
        }

        return actions;
    };

    return {
        selection,
        actionsColumn,
        bulkActionsBar,
        tableSelectionProps,
        confirmBulkCancel,
        confirmCancel,
        confirmBulkDelete,
        cardActionsFor,
    };
}
