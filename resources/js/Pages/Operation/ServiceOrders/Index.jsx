import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDateTime, isBeforeToday } from '@/utils/datetime';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import {
    ServiceOrderCreateForm,
    ServiceOrderEditForm,
} from '@/Pages/Operation/ServiceOrders/Partials/ServiceOrderForm';
import ServiceOrderShowPanel from '@/Pages/Operation/ServiceOrders/Partials/ServiceOrderShowPanel';
import {
    maintenanceStatusLabels,
    maintenanceStatusTones,
    serviceOrderPriorityLabels,
} from '@/config/constants';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { router } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';
import { formatMoney } from '@/utils/money';

import DefaultKanbanCardBody, { KanbanMetaChip } from '@/Components/Kanban/DefaultKanbanCardBody';
import { documentPartyName } from '@/Components/Kanban/kanbanCardMeta';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const formatDate = (value) =>
    value ? new Date(value).toLocaleDateString('pt-BR') : '—';

const customerName = (row) =>
    row.parties?.find((party) => party.role === 'customer' || party.role === 'client')?.partner?.name ?? '—';

const technicianNames = (row) =>
    (row.parties ?? [])
        .filter((party) => party.role === 'technician')
        .map((party) => party.partner?.name)
        .filter(Boolean)
        .join(', ') || '—';

const equipmentSummary = (row) => {
    const equipments = row.metadata?.equipments ?? [];
    if (equipments.length === 0) {
        return row.asset?.serial_number ?? row.asset?.asset_tag ?? '—';
    }

    return equipments.map((item) => item.name || item.serial || 'Equipamento').join(', ');
};

const canEditServiceOrder = (row) => !['cancelled', 'completed'].includes(row.status);

export default function Index({ items, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const confirm = useConfirm();
    const openCreate = () => openModal('create');
    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;
    const editModalProps = modal?.type === 'edit' ? modalProps : null;
    const showModalProps = modal?.type === 'show' ? modalProps : null;

    const handleShow = useCallback((row) => openModal('show', row.id), [openModal]);
    const handleEdit = useCallback((row) => openModal('edit', row.id), [openModal]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: [
            ...(items?.data ?? []),
            ...((kanban?.columns ?? []).flatMap((column) => column.items ?? [])),
        ],
        cancelRoute: (id) => route('operation.service-orders.cancel', id),
        bulkCancelRoute: route('operation.service-orders.bulk-cancel'),
        // QA2-COM-055 (RN-AUD-05): cancelar O.S. (linha e lote) pede o motivo.
        cancelPrompt: documentCancelReasonPrompt,
        bulkCancelPrompt: documentCancelReasonPrompt,
        entityLabel: 'ordem de serviço',
        canCancelRow: (row) => row.status !== 'cancelled' && row.status !== 'completed',
        onEdit: handleEdit,
        canEditRow: canEditServiceOrder,
        extraActions: (row) => [
            {
                key: 'show',
                icon: 'eye',
                label: 'Detalhe',
                onClick: () => handleShow(row),
            },
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `O.S. — ${row.number ?? row.id}`,
                ),
            },
            ...(row.status !== 'cancelled' && row.status !== 'completed'
                ? [{
                    key: 'emit-nfse',
                    icon: 'file-invoice',
                    label: 'Emitir NFS-e',
                    onClick: async () => {
                        const accepted = await confirm({
                            title: 'Emitir NFS-e?',
                            message: `O.S. ${row.number ?? ''}: transmitir NFS-e a partir desta ordem.`,
                            confirmLabel: 'Emitir',
                            cancelLabel: 'Voltar',
                            variant: 'primary',
                        });
                        if (!accepted) {
                            return;
                        }
                        router.post(route('operation.service-orders.emit-nfse', row.id), {}, { preserveScroll: true });
                    },
                }]
                : []),
        ],
    });

    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Nº',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => handleShow(row)}>
                        {row.number || '—'}
                    </ListRecordLink>
                ),
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) => customerName(row),
            },
            {
                key: 'entry_at',
                label: 'Entrada',
                sortable: true,
                render: (row) => formatDateTime(row.entry_at),
            },
            {
                key: 'due_at',
                label: 'Saída',
                sortable: true,
                render: (row) => {
                    const late = ['open', 'in_progress', 'waiting_parts'].includes(row.status) && isBeforeToday(row.due_at);

                    return (
                        <span
                            className={late ? 'font-medium text-rose-700 dark:text-rose-300' : undefined}
                            title={late ? 'Saída vencida' : undefined}
                        >
                            {formatDateTime(row.due_at)}
                        </span>
                    );
                },
            },
            {
                key: 'equipments',
                label: 'Equipamentos',
                render: (row) => equipmentSummary(row),
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge
                        entityType="service_order"
                        value={row.status}
                        labels={maintenanceStatusLabels}
                        tones={maintenanceStatusTones}
                    />
                ),
            },
            {
                key: 'total',
                money: true,
                label: 'Valor',
                sortable: true,
                render: (row) => formatMoney(row.total),
            },
            {
                key: 'priority',
                label: 'Prioridade',
                sortable: true,
                defaultVisible: false,
                render: (row) => serviceOrderPriorityLabels[row.priority] ?? '—',
            },
            {
                key: 'technician',
                label: 'Técnico',
                defaultVisible: false,
                render: (row) => technicianNames(row),
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, handleShow],
    );

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Ordens de serviço"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou observações..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-service-orders"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="service_order"
                kanbanAmountKey="total"
                renderCard={(row) => {
                    const equipment = equipmentSummary(row);

                    return (
                        <DefaultKanbanCardBody
                            row={row}
                            amountKey="total"
                            subtitle={documentPartyName(row)}
                        >
                            {(equipment !== '—' || row.priority) && (
                                <div className="mt-2 flex flex-wrap gap-1.5">
                                    {equipment !== '—' && <KanbanMetaChip>{equipment}</KanbanMetaChip>}
                                    {row.priority && (
                                        <KanbanMetaChip>{serviceOrderPriorityLabels[row.priority] ?? row.priority}</KanbanMetaChip>
                                    )}
                                </div>
                            )}
                        </DefaultKanbanCardBody>
                    );
                }}
                cardActions={cardActionsFor}
                onCardClick={handleShow}
                onRowClick={handleShow}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova O.S.</ListModalOpenButton>}
                emptyTitle="Nenhuma O.S."
                emptyDescription="Abra ordens de serviço com cliente, equipamentos, peças e serviços."
                emptyActionLabel="Nova O.S."
                onEmptyAction={openCreate}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListCreateModalOverlay
                modal={modal?.type === 'create' ? modal : null}
                modalProps={activeCreateProps}
                title="Nova ordem de serviço"
                onClose={closeModal}
            >
                {(props, onClose) => <ServiceOrderCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal?.type === 'edit' ? modal : null}
                modalProps={editModalProps}
                title="Editar ordem de serviço"
                recordKey="record"
                onClose={closeModal}
            >
                {(props, onClose) => <ServiceOrderEditForm {...props} onCancel={onClose} />}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show' ? modal : null}
                modalProps={showModalProps}
                when="show"
                title={showModalProps?.record?.number ? `O.S. ${showModalProps.record.number}` : 'Ordem de serviço'}
                recordKey="record"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <ServiceOrderShowPanel
                        {...props}
                        onClose={onClose}
                        onEdit={canEditServiceOrder(props.record) ? () => handleEdit(props.record) : undefined}
                    />
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.service-orders.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
