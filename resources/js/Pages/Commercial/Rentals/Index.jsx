import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDate, formatDateTime, isCalendarDateBefore } from '@/utils/datetime';
import StatusBadge from '@/Components/StatusBadge';
import ListRecordLink from '@/Components/ListRecordLink';
import { ListEditModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { buildRentalCancelConfirmOptions, rentalCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { RentalQuickForm } from '@/Pages/Commercial/Documents/Partials/RentalQuickForm';
import CommercialDocumentSummaryChips from '@/Pages/Commercial/Partials/CommercialDocumentSummaryChips';
import { commercialScreenItems } from '@/Pages/Commercial/Partials/CommercialScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import RentalShowPanel from '@/Pages/Commercial/Documents/Partials/RentalShowPanel';
import PipelineDocumentShowPanel from '@/Pages/Commercial/Documents/Partials/PipelineDocumentShowPanel';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { router } from '@inertiajs/react';
import { useCallback, useMemo, useRef } from 'react';
import { formatMoney } from '@/utils/money';
import { salesChannelListName, salespersonListName } from '@/utils/listColumns';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'documentFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const canEditRental = (row) => row.status === 'draft';

const canApproveRental = (row) => ['draft', 'negotiation', 'pending'].includes(row.status);

const canCancelRental = (row) => {
    if (row.status === 'cancelled' || row.status === 'completed') {
        return false;
    }

    if (row.cancel_assessment) {
        return row.cancel_assessment.can_cancel;
    }

    return true;
};

export default function Index({ items, filters, tqlSchema, fieldLabels, documentFormProps, modalProps = null, valueSummary = null, kanban = null, summary = null, dashboard = null, exportConfig = null, pipeline = null, statusLabels = null }) {
    const confirm = useConfirm();
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const showRentalModalPropsRef = useRef(null);

    if (modal?.type === 'show-rental' && modalProps) {
        showRentalModalPropsRef.current = modalProps;
    }

    if (modal?.type !== 'show-rental') {
        showRentalModalPropsRef.current = null;
    }

    const activeCreateModalProps = modal?.type === 'rental' ? documentFormProps : modalProps;
    const editRentalModalProps = modal?.type === 'edit-rental' ? modalProps : null;
    const showRentalModalProps = modal?.type === 'show-rental'
        ? (modalProps ?? showRentalModalPropsRef.current)
        : null;
    const duplicateRentalModalProps = modal?.type === 'duplicate' ? modalProps : null;

    const handleEditRental = useCallback((row) => {
        openModal('edit-rental', row.id);
    }, [openModal]);

    const handleShowRental = useCallback((row) => {
        openModal('show-rental', row.id);
    }, [openModal]);

    const handleDuplicateRental = useCallback((row) => {
        openModal('duplicate', row.id);
    }, [openModal]);

    const handleApproveRental = useCallback(async (row) => {
        const accepted = await confirm({
            title: 'Aprovar locação',
            message: `Confirmar aprovação da locação ${row.number ?? ''}? Depois disso será possível faturar, enviar equipamentos e vincular O.S. ao contrato.`,
            confirmLabel: 'Aprovar',
        });

        if (!accepted) {
            return;
        }

        router.post(route('commercial.rentals.transition', row.id), { status: 'approved' }, { preserveScroll: true });
    }, [confirm]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        entityLabel: pipeline?.entityLabel ?? 'locação',
        canCancelRow: canCancelRental,
        getCancelConfirmOptions: (row) => (
            pipeline
                ? null
                : buildRentalCancelConfirmOptions(row.cancel_assessment ?? null)
        ),
        bulkCancelPrompt: pipeline ? null : rentalCancelReasonPrompt,
        onEdit: pipeline ? undefined : handleEditRental,
        canEditRow: pipeline ? () => false : canEditRental,
        extraActions: (row) => [
            ...(!pipeline && canApproveRental(row) ? [{
                key: 'approve',
                icon: 'check',
                label: 'Aprovar',
                onClick: () => handleApproveRental(row),
            }] : []),
            {
                key: 'show-rental',
                icon: 'eye',
                label: pipeline?.showLabel ?? 'Ver locação',
                onClick: () => handleShowRental(row),
            },
        ],
        menuActions: (row) => [
            ...(!pipeline && canEditRental(row) ? [{
                key: 'duplicate',
                icon: 'copy',
                label: 'Duplicar',
                onClick: () => handleDuplicateRental(row),
            }] : []),
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `${pipeline?.printPrefix ?? 'Locação'} — ${row.number ?? row.id}`,
                ),
            },
        ],
    });

    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Número',
                sortable: true,
                render: (row) => (
                    !pipeline && canEditRental(row) ? (
                        <ListRecordLink onClick={() => handleEditRental(row)}>
                            {row.number || '—'}
                        </ListRecordLink>
                    ) : (
                        <ListRecordLink onClick={() => handleShowRental(row)}>
                            {row.number || '—'}
                        </ListRecordLink>
                    )
                ),
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) =>
                    row.parties?.find((party) => party.role === 'customer' || party.role === 'client')?.partner?.name ?? '—',
            },
            {
                key: 'salesperson',
                label: 'Vendedor',
                render: (row) => salespersonListName(row) ?? '—',
            },
            {
                key: 'sales_channel',
                label: 'Canal',
                render: (row) => salesChannelListName(row) ?? '—',
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <span className="inline-flex flex-wrap items-center gap-1">
                        <StatusBadge
                            entityType={pipeline ? undefined : 'rental'}
                            value={row.status}
                            labels={pipeline ? (statusLabels ?? {}) : commercialDocumentStatusLabels}
                            tones={commercialDocumentStatusTones}
                        />
                        {row.expired_without_shipment ? (
                            <span
                                className="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200"
                                title="O período terminou e nada foi enviado. Reprograme ou cancele a locação."
                            >
                                Vencida sem envio
                            </span>
                        ) : null}
                    </span>
                ),
            },
            {
                key: 'branch',
                label: 'Filial',
                defaultVisible: false,
                render: (row) => row.branch?.name ?? '—',
            },
            {
                key: 'subtotal',
                money: true,
                label: 'Subtotal',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatMoney(row.subtotal),
            },
            {
                key: 'discount',
                money: true,
                label: 'Desconto',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatMoney(row.discount),
            },
            {
                key: 'total',
                money: true,
                label: 'Total',
                sortable: true,
                render: (row) => (
                    <span className="font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatMoney(row.total)}</span>
                ),
            },
            {
                key: 'issue_date',
                label: 'Emissão',
                sortable: true,
                defaultVisible: Boolean(pipeline),
                render: (row) => formatDate(row.issue_date),
            },
            ...(pipeline?.kind === 'proposal' ? [{
                key: 'valid_until',
                label: 'Validade',
                sortable: true,
                render: (row) => {
                    const late = ['draft', 'pending'].includes(row.status) && isCalendarDateBefore(row.valid_until);

                    return (
                        <span
                            className={late ? 'font-medium text-rose-700 dark:text-rose-300' : undefined}
                            title={late ? 'Validade vencida' : undefined}
                        >
                            {formatDate(row.valid_until)}
                        </span>
                    );
                },
            }] : []),
            ...(!pipeline ? [{
                key: 'start_date',
                label: 'Início',
                sortable: true,
                render: (row) => formatDate(row.start_date),
            },
            {
                key: 'end_date',
                label: 'Fim',
                sortable: true,
                render: (row) => {
                    const late = row.status === 'active' && isCalendarDateBefore(row.end_date);

                    return (
                        <span
                            className={late ? 'font-medium text-rose-700 dark:text-rose-300' : undefined}
                            title={late ? 'Fim vencido' : undefined}
                        >
                            {formatDate(row.end_date)}
                        </span>
                    );
                },
            }] : []),
            {
                key: 'notes',
                label: 'Observações',
                defaultVisible: false,
                render: (row) => row.notes || '—',
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            {
                key: 'updated_at',
                label: 'Atualizado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.updated_at),
            },
            actionsColumn,
        ],
        [actionsColumn, handleEditRental, handleShowRental, pipeline, statusLabels],
    );

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title={pipeline?.title ?? 'Locações'}
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou cliente..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey={pipeline?.storageKey ?? 'list-columns-commercial-rentals'}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled={!pipeline}
                kanbanEntity="rental"
                kanbanAmountKey="total"
                cardActions={cardActionsFor}
                onCardClick={handleShowRental}
                onRowClick={handleShowRental}
                moreActions={commercialScreenItems('commercial.rentals.index')}
                headerActions={pipeline ? null : (
                    <>
                        <ListModalOpenButton onClick={() => openModal('rental')}>
                            Nova locação
                        </ListModalOpenButton>
                    </>
                )}
                emptyTitle={pipeline?.emptyTitle ?? 'Nenhuma locação'}
                emptyDescription={pipeline?.emptyDescription ?? 'Crie locações em uma única tela com faturamento configurado na hora.'}
                emptyActionLabel={pipeline ? undefined : 'Nova locação'}
                onEmptyAction={pipeline ? undefined : () => openModal('rental')}
                topContent={dashboard?.kpis?.length
                    ? logisticsDashboardTop(dashboard, { filters, listOnly })
                    : (summary?.total?.count > 0 || filters.summary_card ? (
                        <CommercialDocumentSummaryChips
                            summary={summary}
                            filters={filters}
                            listOnly={listOnly}
                            entityType="rental"
                        />
                    ) : null)}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListModalOverlay
                modal={modal}
                modalProps={activeCreateModalProps}
                when="rental"
                title="Nova locação"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <RentalQuickForm {...props} onCancel={onClose} />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                modalProps={duplicateRentalModalProps}
                when="duplicate"
                title="Duplicar locação"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <RentalQuickForm {...props} onCancel={onClose} />
                )}
            </ListModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editRentalModalProps}
                when="edit-rental"
                title="Editar locação"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <RentalQuickForm {...props} onCancel={onClose} />
                )}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                modalProps={showRentalModalProps}
                when="show-rental"
                title={(pipeline ? showRentalModalProps?.document?.number : showRentalModalProps?.rental?.number) || (pipeline?.printPrefix ?? 'Locação')}
                size="fullscreen"
                recordKey={pipeline ? 'document' : 'rental'}
                onClose={closeModal}
            >
                {(props, onClose) => (
                    pipeline
                        // QA2-COM-038: negociação e proposta não abrem o painel nem as ações de locação.
                        ? <PipelineDocumentShowPanel {...props} onClose={onClose} />
                        : <RentalShowPanel {...props} onClose={onClose} />
                )}
            </ListModalOverlay>

            {!pipeline && (
                <CommercialDocumentListAssistant
                    route="commercial.rentals.index"
                    search={filters?.search ?? ''}
                    tql={filters?.tql ?? ''}
                    recordId={modal?.recordId ?? null}
                />
            )}
        </>
    );
}
