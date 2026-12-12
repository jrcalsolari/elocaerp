import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import MovementKanbanCard from '@/Components/Kanban/MovementKanbanCard';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { formatProductLabel } from '@/utils/productLabel';
import { formatQty } from '@/utils/quantity';
import ListRecordLink from '@/Components/ListRecordLink';
import RecordShowPanel from '@/Components/RecordShowPanel';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { useConfirm } from '@/Components/ConfirmDialog';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import { RentalReturnCreateForm } from '@/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm';
import { returnStatusLabels, returnStatusTones, shipmentStatusLabels } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { logisticsScreenItems, logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { openCommercialDocument } from '@/utils/commercialDocumentLink';
import { router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban'];

const physicallyReceived = new Set(['received', 'in_inspection', 'completed']);

function formatReturnedAt(row) {
    if (!physicallyReceived.has(row?.status)) {
        return '—';
    }

    return formatDate(row.returned_at);
}

const returnConditionLabels = {
    good: 'Bom',
    damaged: 'Danificado',
    missing: 'Ausente',
};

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
    const returnCatalog = useStatusCatalog('stock_return');
    const confirm = useConfirm();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;

    const handleGenerateServiceOrder = async (row) => {
        const accepted = await confirm({
            title: 'Gerar ordem de serviço?',
            message: 'Uma ordem de serviço será criada a partir deste retorno.',
            confirmLabel: 'Gerar ordem de serviço',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.rental-returns.generate-service-order', row.id), {}, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: () => openModal('show', row.id),
        });
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCrudListPage({
        rows: items?.data ?? [],
        destroyRoute: (id) => route('operation.rental-returns.destroy', id),
        bulkDestroyRoute: route('operation.rental-returns.bulk-destroy'),
        entityLabel: 'retorno',
        extraActions: (row) => {
            const actions = [
                {
                    key: 'show',
                    icon: 'eye',
                    label: 'Detalhe',
                    onClick: () => openModal('show', row.id),
                },
            ];

            if (serviceOrderLogistics?.rental_return_mode === 'manual') {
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
                        {row.document?.number ?? 'Retorno'}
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
                    <StatusBadge entityType="stock_return" value={row.status} labels={returnStatusLabels} tones={returnStatusTones} />
                ),
            },
            {
                key: 'warehouse',
                label: 'Depósito',
                render: (row) => row.warehouse?.name ?? '—',
            },
            {
                key: 'shipment',
                label: 'Envio',
                defaultVisible: false,
                render: (row) =>
                    row.shipment ? (shipmentCatalog.labels?.[row.shipment.status] ?? shipmentStatusLabels[row.shipment.status] ?? row.shipment.status) : '—',
            },
            {
                key: 'returned_at',
                label: 'Devolvido em',
                sortable: true,
                render: (row) => formatReturnedAt(row),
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
        [actionsColumn, openModal, shipmentCatalog],
    );

    const showModalProps = modal?.type === 'show' ? modalProps : null;

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Retornos de locação"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar locação, cliente ou depósito..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-rental-returns"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="stock_return"
                renderCard={(row) => <MovementKanbanCard row={row} fallbackTitle="Retorno" />}
                cardActions={cardActionsFor}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={logisticsScreenItems('operation.rental-returns.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={openCreate}>Novo retorno</ListModalOpenButton>
                    </>
                )}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                emptyTitle="Nenhum retorno"
                emptyDescription="Registre o retorno físico de equipamentos de locação."
                emptyActionLabel="Novo retorno"
                onEmptyAction={openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={activeCreateProps}
                title="Novo retorno de locação"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <RentalReturnCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showModalProps?.record?.document?.number
                    ? `Retorno — ${showModalProps.record.document.number}`
                    : 'Retorno'}
                size="fullscreen"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => (
                    <div className="space-y-4">
                        <RecordShowPanel
                            title={props.record.document?.number ? `Retorno · ${props.record.document.number}` : 'Retorno'}
                            eyebrow="Retorno"
                            eyebrowIcon="rotate-left"
                            status={props.record.status}
                            actions={(
                                <>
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
                                    value: returnCatalog.labels?.[props.record.status] ?? returnStatusLabels[props.record.status] ?? props.record.status,
                                },
                                { label: 'Documento', value: props.record.document?.number },
                                {
                                    label: 'Cliente',
                                    value: props.record.document?.customer?.partner?.name,
                                },
                                { label: 'Depósito', value: props.record.warehouse?.name },
                                { label: 'Devolvido em', value: formatReturnedAt(props.record) },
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
                        <div>
                            <h2 className="mb-2 text-sm font-semibold text-gray-700 dark:text-gray-200">Itens</h2>
                            <div className="overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
                                <table className="min-w-full text-sm">
                                    <thead className="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                        <tr>
                                            <th className="px-4 py-2 font-medium">Equipamento</th>
                                            <th className="px-4 py-2 font-medium">S/N</th>
                                            <th className="px-4 py-2 text-right font-medium">Quantidade</th>
                                            <th className="px-4 py-2 font-medium">Condição</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                        {(props.record.items ?? []).length === 0 && (
                                            <tr>
                                                <td colSpan={4} className="py-3 text-gray-500">Nenhum item retornado.</td>
                                            </tr>
                                        )}
                                        {(props.record.items ?? []).map((item) => (
                                            <tr key={item.id}>
                                                <td className="px-4 py-3 font-medium text-gray-900 dark:text-gray-100">
                                                    {formatProductLabel(item.product, 'Produto')}
                                                </td>
                                                <td className="px-4 py-3 text-gray-600 dark:text-gray-300">
                                                    {item.asset?.serial_number || item.asset?.asset_tag || '—'}
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">{formatQty(item.quantity)}</td>
                                                <td className="px-4 py-3">
                                                    {item.condition
                                                        ? (returnConditionLabels[item.condition] ?? item.condition)
                                                        : '—'}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.rental-returns.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
