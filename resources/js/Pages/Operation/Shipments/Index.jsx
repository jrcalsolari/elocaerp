import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import MovementKanbanCard from '@/Components/Kanban/MovementKanbanCard';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { formatProductLabel } from '@/utils/productLabel';
import { formatQty } from '@/utils/quantity';
import ListRecordLink from '@/Components/ListRecordLink';
import RecordShowPanel from '@/Components/RecordShowPanel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { useConfirm } from '@/Components/ConfirmDialog';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { ShipmentCreateForm } from '@/Pages/Operation/Shipments/Partials/ShipmentCreateForm';
import { shipmentStatusLabels, shipmentStatusTones } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { logisticsScreenItems, logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { openCommercialDocument } from '@/utils/commercialDocumentLink';
import { router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban', 'summary'];

const physicallyDispatched = new Set(['shipped', 'in_transit', 'delivered', 'completed']);

function formatShippedAt(row) {
    if (!physicallyDispatched.has(row?.status)) {
        return '—';
    }

    return formatDate(row.shipped_at ?? row.occurred_at);
}

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    createFormProps,
    modalProps = null,
    kanban = null,
    exportConfig = null,
    dashboard = null,
    serviceOrderLogistics = null,
}) {
    const shipmentCatalog = useStatusCatalog('shipment');
    const confirm = useConfirm();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;

    const openShipmentPrint = (row) => {
        openPrintPreview(
            absoluteRoute('operation.shipments.print', row.id),
            `Romaneio — ${row.document?.number ?? row.id}`,
        );
    };

    const handleGenerateServiceOrder = async (row) => {
        const accepted = await confirm({
            title: 'Gerar ordem de serviço?',
            message: 'Uma ordem de serviço será criada a partir deste envio.',
            confirmLabel: 'Gerar ordem de serviço',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.shipments.generate-service-order', row.id), {}, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: () => openModal('show', row.id),
        });
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCrudListPage({
        rows: items?.data ?? [],
        destroyRoute: (id) => route('operation.shipments.destroy', id),
        bulkDestroyRoute: route('operation.shipments.bulk-destroy'),
        entityLabel: 'envio',
        extraActions: (row) => {
            const actions = [
                {
                    key: 'print',
                    icon: 'print',
                    label: 'Imprimir',
                    onClick: () => openShipmentPrint(row),
                },
                {
                    key: 'show',
                    icon: 'eye',
                    label: 'Detalhe',
                    onClick: () => openModal('show', row.id),
                },
            ];

            if (serviceOrderLogistics?.shipment_mode === 'manual') {
                actions.push({
                    key: 'service-order',
                    icon: 'wrench',
                    label: 'Gerar ordem de serviço',
                    onClick: () => handleGenerateServiceOrder(row),
                });
            }

            return actions;
        },
    });

    const columns = useMemo(
        () => [
            {
                key: 'document',
                label: 'Locação',
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('show', row.id)}>
                        {row.document?.number ?? 'Envio'}
                    </ListRecordLink>
                ),
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) => row.document?.customer?.partner?.name ?? '—',
            },
            {
                key: 'items',
                label: 'Equipamentos',
                render: (row) => {
                    const names = (row.items ?? []).map((item) => item.product?.name).filter(Boolean);

                    if (names.length === 0) {
                        return '—';
                    }

                    if (names.length <= 2) {
                        return names.join(', ');
                    }

                    return `${names.slice(0, 2).join(', ')} +${names.length - 2}`;
                },
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge entityType="shipment" value={row.status} labels={shipmentStatusLabels} tones={shipmentStatusTones} />
                ),
            },
            {
                key: 'warehouse',
                label: 'Depósito',
                render: (row) => row.warehouse?.name ?? '—',
            },
            {
                key: 'branch',
                label: 'Filial',
                defaultVisible: false,
                render: (row) => row.branch?.name ?? '—',
            },
            {
                key: 'carrier',
                label: 'Transportadora',
                defaultVisible: false,
                render: (row) => row.carrier?.name ?? '—',
            },
            {
                key: 'scheduled_date',
                label: 'Previsto',
                sortable: true,
                render: (row) => formatDate(row.scheduled_date),
            },
            {
                key: 'occurred_at',
                label: 'Enviado em',
                sortable: true,
                render: (row) => formatShippedAt(row),
            },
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
            actionsColumn,
        ],
        [actionsColumn, openModal],
    );

    const showModalProps = modal?.type === 'show' ? modalProps : null;
    const showRecord = showModalProps?.record;

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Envios"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar locação, cliente ou depósito..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-shipments"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="shipment"
                renderCard={(row) => <MovementKanbanCard row={row} fallbackTitle="Envio" />}
                cardActions={cardActionsFor}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={logisticsScreenItems('operation.shipments.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={openCreate}>Novo envio</ListModalOpenButton>
                    </>
                )}
                emptyTitle="Nenhum envio"
                emptyDescription="Registre envios a partir de locações confirmadas."
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                emptyActionLabel="Novo envio"
                onEmptyAction={openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={activeCreateProps}
                title="Novo envio"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <ShipmentCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showRecord?.document?.number ? `Envio — ${showRecord.document.number}` : 'Envio'}
                size="fullscreen"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => (
                    <div className="space-y-4">
                        <RecordShowPanel
                            title={props.record.document?.number ? `Envio · ${props.record.document.number}` : 'Envio'}
                            eyebrow="Envio"
                            eyebrowIcon="truck"
                            status={props.record.status}
                            actions={(
                                <>
                                    <SecondaryButton
                                        type="button"
                                        icon="print"
                                        onClick={() => openShipmentPrint(props.record)}
                                    >
                                        Imprimir
                                    </SecondaryButton>
                                    {props.canGenerateServiceOrder ? (
                                        <PrimaryButton
                                            type="button"
                                            icon="wrench"
                                            onClick={() => handleGenerateServiceOrder(props.record)}
                                        >
                                            Gerar ordem de serviço
                                        </PrimaryButton>
                                    ) : null}
                                </>
                            )}
                            fields={[
                                {
                                    label: 'Situação',
                                    value: shipmentCatalog.labels?.[props.record.status] ?? shipmentStatusLabels[props.record.status] ?? props.record.status,
                                },
                                { label: 'Documento', value: props.record.document?.number },
                                {
                                    label: 'Cliente',
                                    value: props.record.document?.customer?.partner?.name,
                                },
                                { label: 'Depósito', value: props.record.warehouse?.name },
                                { label: 'Filial', value: props.record.branch?.name },
                                { label: 'Transportadora', value: props.record.carrier?.name },
                                { label: 'Previsto', value: formatDate(props.record.scheduled_date) },
                                { label: 'Enviado em', value: formatShippedAt(props.record) },
                                { label: 'Observações', value: props.record.notes, span: 2 },
                            ]}
                        />
                        {(props.serviceOrders ?? []).length > 0 && (
                            <section className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                                <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Ordens de serviço</h3>
                                <ul className="mt-2 space-y-1 text-sm">
                                    {props.serviceOrders.map((order) => (
                                        <li key={order.id}>
                                            <button
                                                type="button"
                                                className="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                                                onClick={() => openCommercialDocument({ id: order.id, type: 'service_order' })}
                                            >
                                                {order.number ?? order.id}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            </section>
                        )}
                        {(props.record.items ?? []).length > 0 && (
                            <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                                <table className="min-w-full text-sm">
                                    <thead className="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">Equipamento</th>
                                            <th className="px-4 py-2 font-medium">SKU</th>
                                            <th className="px-4 py-2 text-right font-medium">Quantidade</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {props.record.items.map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                                                    {formatProductLabel(item.product, 'Produto')}
                                                </td>
                                                <td className="px-4 py-3 text-gray-600 dark:text-gray-300">{item.product?.sku ?? '—'}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{formatQty(item.quantity)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.shipments.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
