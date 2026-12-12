import BulkActionsBar from '@/Components/BulkActionsBar';
import { useBulkSelection } from '@/hooks/useBulkSelection';
import { usePermission } from '@/hooks/usePermission';
import { useCrudListActions } from '@/utils/listActions';
import { useMemo } from 'react';

export function useCrudListPage({
    rows = [],
    openModal,
    destroyRoute,
    bulkDestroyRoute,
    entityLabel = 'registro',
    extraActions,
    getDestroyConfirmOptions,
    updatePermission = null,
    deletePermission = null,
}) {
    const { can } = usePermission();
    const canUpdate = !updatePermission || can(updatePermission);
    const canDelete = !deletePermission || can(deletePermission);

    const selection = useBulkSelection(rows);

    const { confirmBulkDelete, confirmDelete, buildActionsColumn } = useCrudListActions({
        openModal,
        destroyRoute,
        bulkDestroyRoute,
        entityLabel,
        onAfterDelete: () => selection.clear(),
        getDestroyConfirmOptions,
    });

    const actionsColumn = useMemo(
        () => buildActionsColumn(extraActions, { canUpdate, canDelete }),
        [buildActionsColumn, extraActions, canUpdate, canDelete],
    );

    const bulkActionsBar = canDelete && bulkDestroyRoute ? (
        <BulkActionsBar
            count={selection.count}
            onDelete={() => confirmBulkDelete(selection.ids, selection.clear)}
            onClear={selection.clear}
        />
    ) : null;

    const tableSelectionProps = {
        selectable: Boolean(bulkDestroyRoute && canDelete),
        selectedIds: selection.ids,
        onToggleRow: selection.toggle,
        onToggleAll: selection.toggleAll,
        isAllSelected: selection.isAllSelected,
        isIndeterminate: selection.isIndeterminate,
    };

    const cardActionsFor = (row) => {
        const extras = typeof extraActions === 'function' ? extraActions(row) : extraActions ?? [];
        const actions = extras.map((action) => ({ placement: 'inline', ...action }));

        if (openModal && canUpdate) {
            actions.push({
                key: 'edit',
                icon: 'pen',
                label: 'Editar',
                placement: 'inline',
                onClick: () => openModal('edit', row.id),
            });
        }

        if (destroyRoute && canDelete) {
            actions.push({
                key: 'delete',
                icon: 'trash',
                label: 'Excluir',
                placement: 'inline',
                tone: 'danger',
                onClick: () => confirmDelete(row),
            });
        }

        return actions;
    };

    return {
        selection,
        actionsColumn,
        bulkActionsBar,
        tableSelectionProps,
        confirmBulkDelete,
        confirmDelete,
        cardActionsFor,
    };
}
