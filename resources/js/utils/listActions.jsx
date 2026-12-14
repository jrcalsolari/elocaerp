import { useConfirm } from '@/Components/ConfirmDialog';
import { pluralizeEntityLabel } from '@/utils/newEntityLabel';
import TableRowActions from '@/Components/TableRowActions';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import { router } from '@inertiajs/react';
import { useCallback } from 'react';

function bulkEntityLabel(count, entityLabel) {
    return count === 1 ? entityLabel : pluralizeEntityLabel(entityLabel);
}

export function useCrudListActions({
    openModal,
    destroyRoute,
    bulkDestroyRoute,
    entityLabel = 'registro',
    onAfterDelete,
    getDestroyConfirmOptions,
}) {
    const confirm = useConfirm();

    const confirmDelete = useCallback(
        async (rowOrId) => {
            const row = rowOrId && typeof rowOrId === 'object' ? rowOrId : null;
            const id = row?.id ?? rowOrId;
            const customOptions = getDestroyConfirmOptions?.(row ?? { id });
            const accepted = await confirm({
                title: customOptions?.title ?? `Excluir ${entityLabel}?`,
                message: customOptions?.message ?? 'Esta ação não pode ser desfeita.',
                confirmLabel: customOptions?.confirmLabel ?? 'Excluir',
                prompt: customOptions?.prompt,
            });

            if (!accepted) {
                return;
            }

            if (customOptions?.confirmValue && accepted !== customOptions.confirmValue) {
                return;
            }

            router.delete(destroyRoute(id), {
                preserveScroll: true,
                onSuccess: onAfterDelete,
            });
        },
        [confirm, destroyRoute, entityLabel, getDestroyConfirmOptions, onAfterDelete],
    );

    const confirmBulkDelete = useCallback(
        async (ids, clearSelection) => {
            if (!ids.length || !bulkDestroyRoute) {
                return;
            }

            const accepted = await confirm({
                title: `Excluir ${ids.length} ${bulkEntityLabel(ids.length, entityLabel)}?`,
                message: 'Esta ação não pode ser desfeita.',
                confirmLabel: 'Excluir selecionados',
            });

            if (!accepted) {
                return;
            }

            router.post(bulkDestroyRoute, { ids }, {
                preserveScroll: true,
                onSuccess: () => {
                    clearSelection?.();
                    onAfterDelete?.();
                },
            });
        },
        [confirm, bulkDestroyRoute, entityLabel, onAfterDelete],
    );

    const buildActionsColumn = useCallback(
        (extraActions, options = {}) => {
            const { canUpdate = true, canDelete = true } = options;

            return {
                key: 'actions',
                label: '',
                render: (row) => (
                    <TableRowActions
                        onEdit={openModal && canUpdate ? () => openModal('edit', row.id) : undefined}
                        onDelete={destroyRoute && canDelete ? () => confirmDelete(row) : undefined}
                        extraActions={
                            typeof extraActions === 'function' ? extraActions(row) : extraActions
                        }
                    />
                ),
            };
        },
        [confirmDelete, destroyRoute, openModal],
    );

    return {
        confirmDelete,
        confirmBulkDelete,
        buildActionsColumn,
    };
}

export function useCancelListActions({
    cancelRoute,
    bulkCancelRoute,
    destroyRoute,
    bulkDestroyRoute,
    entityLabel = 'registro',
    onAfterCancel,
    onAfterDelete,
    canCancelRow = () => true,
    canDeleteRow = () => true,
    getCancelConfirmOptions,
    onEdit,
    canEditRow = () => false,
    extraActions,
    menuActions,
    cancelRowLabel = 'Cancelar',
    bulkCancelPrompt = null,
    cancelPrompt = null,
}) {
    const confirm = useConfirm();

    const confirmCancel = useCallback(
        async (id, row) => {
            const customOptions = getCancelConfirmOptions?.(row);
            const accepted = await confirm({
                title: customOptions?.title ?? `Cancelar ${entityLabel}?`,
                message: customOptions?.message
                    ?? 'O registro será marcado como cancelado e permanecerá no histórico.',
                confirmLabel: customOptions?.confirmLabel ?? 'Sim, cancelar',
                cancelLabel: customOptions?.cancelLabel ?? 'Voltar',
                // QA2-COM-055 (RN-AUD-05): documento com efeito pede o motivo também no cancelamento unitário.
                prompt: customOptions?.prompt ?? cancelPrompt ?? null,
            });

            if (!accepted) {
                return;
            }

            // Com `prompt` (ex.: motivo obrigatório do cancelamento de locação), o confirm devolve o texto digitado.
            router.post(cancelRoute(id), typeof accepted === 'string' ? { reason: accepted } : {}, {
                preserveScroll: true,
                onSuccess: onAfterCancel,
            });
        },
        [confirm, cancelRoute, cancelPrompt, entityLabel, getCancelConfirmOptions, onAfterCancel],
    );

    const confirmBulkCancel = useCallback(
        async (ids, clearSelection) => {
            if (!ids.length || !bulkCancelRoute) {
                return;
            }

            const accepted = await confirm({
                title: `Cancelar ${ids.length} ${bulkEntityLabel(ids.length, entityLabel)}?`,
                message: 'Os registros serão marcados como cancelados e permanecerão no histórico.',
                confirmLabel: 'Sim, cancelar selecionados',
                cancelLabel: 'Voltar',
                prompt: bulkCancelPrompt ?? null,
            });

            if (!accepted) {
                return;
            }

            router.post(bulkCancelRoute, typeof accepted === 'string' ? { ids, reason: accepted } : { ids }, {
                preserveScroll: true,
                onSuccess: () => {
                    clearSelection?.();
                    onAfterCancel?.();
                },
            });
        },
        [confirm, bulkCancelRoute, bulkCancelPrompt, entityLabel, onAfterCancel],
    );

    const confirmDelete = useCallback(
        async (id) => {
            const accepted = await confirm({
                title: `Excluir ${entityLabel}?`,
                message: 'Esta ação não pode ser desfeita.',
                confirmLabel: 'Excluir',
            });

            if (!accepted) {
                return;
            }

            router.delete(destroyRoute(id), {
                preserveScroll: true,
                onSuccess: onAfterDelete ?? onAfterCancel,
            });
        },
        [confirm, destroyRoute, entityLabel, onAfterCancel, onAfterDelete],
    );

    const confirmBulkDelete = useCallback(
        async (ids, clearSelection) => {
            if (!ids.length || !bulkDestroyRoute) {
                return;
            }

            const accepted = await confirm({
                title: `Excluir ${ids.length} ${bulkEntityLabel(ids.length, entityLabel)}?`,
                message: 'Esta ação não pode ser desfeita.',
                confirmLabel: 'Excluir selecionados',
            });

            if (!accepted) {
                return;
            }

            router.post(bulkDestroyRoute, { ids }, {
                preserveScroll: true,
                onSuccess: () => {
                    clearSelection?.();
                    onAfterDelete?.();
                    onAfterCancel?.();
                },
            });
        },
        [confirm, bulkDestroyRoute, entityLabel, onAfterCancel, onAfterDelete],
    );

    const buildActionsColumn = useCallback(
        () => ({
            key: 'actions',
            label: '',
            render: (row) => {
                const extras = typeof extraActions === 'function' ? extraActions(row) : extraActions ?? [];
                const overflow = typeof menuActions === 'function' ? menuActions(row) : menuActions ?? [];
                const menuItems = [...overflow];

                if (cancelRoute && canCancelRow(row)) {
                    menuItems.push({
                        key: 'cancel',
                        icon: 'ban',
                        label: cancelRowLabel,
                        onClick: () => confirmCancel(row.id, row),
                    });
                }

                return (
                    <div className="flex items-center gap-1">
                        <TableRowActions
                            onEdit={onEdit && canEditRow(row) ? () => onEdit(row) : undefined}
                            onDelete={
                                destroyRoute && canDeleteRow(row)
                                    ? () => confirmDelete(row.id)
                                    : undefined
                            }
                            extraActions={extras}
                        />
                        {menuItems.length > 0 ? <TableRowActionsMenu items={menuItems} /> : null}
                    </div>
                );
            },
        }),
        [canCancelRow, canDeleteRow, canEditRow, cancelRoute, cancelRowLabel, confirmCancel, confirmDelete, destroyRoute, extraActions, menuActions, onEdit],
    );

    return {
        confirmCancel,
        confirmBulkCancel,
        confirmDelete,
        confirmBulkDelete,
        buildActionsColumn,
    };
}

export function buildCrudActionsColumn({
    onEdit,
    onDelete,
    extraActions,
}) {
    return {
        key: 'actions',
        label: '',
        render: (row) => (
            <TableRowActions
                onEdit={onEdit ? () => onEdit(row) : undefined}
                onDelete={onDelete ? () => onDelete(row) : undefined}
                extraActions={
                    typeof extraActions === 'function' ? extraActions(row) : extraActions
                }
            />
        ),
    };
}
