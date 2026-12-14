import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import { formatDateTime } from '@/utils/datetime';
import { ListCreateModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { PurchaseCreateForm } from '@/Pages/Operation/Purchases/Partials/PurchaseCreateForm';
import PurchaseShowPanel from '@/Pages/Operation/Purchases/Partials/PurchaseShowPanel';
import NfeXmlImportModal from '@/Components/Fiscal/NfeXmlImportModal';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { isPurchaseCancellable, isPurchaseDeletable } from '@/utils/purchaseStatus';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';
import { commercialPurchaseColumns } from '@/config/commercialDocumentListColumns';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const columns = [
    ...commercialPurchaseColumns({ entityType: 'purchase', formatDateTime }),
    {
        key: 'created_at',
        label: 'Cadastrado em',
        sortable: true,
        defaultVisible: false,
        render: (row) => formatDateTime(row.created_at),
    },
];

export default function Index({ items, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, valueSummary = null, kanban = null, exportConfig = null, dashboard = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const openCreate = () => openModal('create');
    const [xmlImportOpen, setXmlImportOpen] = useState(false);
    const activeCreateModalProps = modal?.type === 'create' ? createFormProps : modalProps;
    const showModalProps = modal?.type === 'show-purchase' ? modalProps : null;
    const editModalProps = modal?.type === 'edit-purchase' ? modalProps : null;

    const handleShowPurchase = useCallback((row) => openModal('show-purchase', row.id), [openModal]);
    const handleEditPurchase = useCallback((row) => openModal('edit-purchase', row.id), [openModal]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        bulkCancelPrompt: documentCancelReasonPrompt,
        cancelPrompt: documentCancelReasonPrompt,
        destroyRoute: (id) => route('operation.purchases.destroy', id),
        bulkDestroyRoute: route('operation.purchases.bulk-destroy'),
        entityLabel: 'compra',
        canCancelRow: (row) => isPurchaseCancellable(row.status),
        canDeleteRow: (row) => isPurchaseDeletable(row.status),
        extraActions: (row) => [
            {
                key: 'show-purchase',
                icon: 'eye',
                label: 'Visualizar',
                onClick: () => handleShowPurchase(row),
            },
            ...(row.status !== 'cancelled' && row.status !== 'approved'
                ? [{
                    key: 'edit-purchase',
                    icon: 'pen',
                    label: 'Editar',
                    onClick: () => handleEditPurchase(row),
                }]
                : []),
            ...(row.metadata?.fiscal_document_id
                ? [{
                    key: 'print-danfe',
                    icon: 'file-pdf',
                    label: 'Imprimir DANFE',
                    onClick: () => openPrintPreview(
                        absoluteRoute('fiscal.documents.danfe', row.metadata.fiscal_document_id),
                        `DANFE — ${row.metadata?.nfe_number ?? row.number}`,
                    ),
                }]
                : []),
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir compra',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `Compra — ${row.number ?? row.id}`,
                ),
            },
            ...(row.financial_titles?.length || row.status === 'approved'
                ? [{
                    key: 'financial',
                    icon: 'wallet',
                    label: 'Ver no financeiro',
                    onClick: () => {
                        router.visit(workspacePathname(route('financial.titles.payable')), {
                            preserveState: true,
                            preserveScroll: true,
                            onSuccess: () => reloadListData({ commercial_document_id: row.id }),
                        });
                    },
                }]
                : []),
        ],
    });

    const displayColumns = useMemo(() => [
        {
            key: 'number',
            label: 'Número',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => handleShowPurchase(row)}>
                    {row.number || '—'}
                </ListRecordLink>
            ),
        },
        ...columns,
        actionsColumn,
    ], [actionsColumn, handleShowPurchase]);

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Compras"
                columns={displayColumns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou fornecedor..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-purchases-v2"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="purchase"
                kanbanAmountKey="total"
                cardActions={cardActionsFor}
                onCardClick={handleShowPurchase}
                onRowClick={handleShowPurchase}
                moreActions={[
                    { key: 'import-xml', icon: 'file-import', label: 'Importar XML da NF-e', onClick: () => setXmlImportOpen(true) },
                    { key: 'purchase-quotes', route: 'operation.purchase-quotes.index', icon: 'file-invoice-dollar', label: 'Cotações', section: 'Ir para' },
                ]}
                headerActions={(
                    <ListModalOpenButton onClick={openCreate}>
                        Nova compra
                    </ListModalOpenButton>
                )}
                emptyTitle="Nenhuma compra"
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <NfeXmlImportModal
                open={xmlImportOpen}
                onClose={() => setXmlImportOpen(false)}
                importRoute={route('operation.purchases.import-xml')}
            />

            <ListCreateModalOverlay
                modal={modal?.type === 'create' ? modal : null}
                modalProps={activeCreateModalProps}
                title="Nova compra"
                onClose={closeModal}
            >
                {(props, onClose) => <PurchaseCreateForm {...props} onCancel={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-purchase' ? modal : null}
                modalProps={showModalProps}
                when="show-purchase"
                title={showModalProps?.purchase?.number ? `Compra — ${showModalProps.purchase.number}` : 'Detalhe da compra'}
                recordKey="purchase"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PurchaseShowPanel {...props} onClose={onClose} />}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'edit-purchase' ? modal : null}
                modalProps={editModalProps}
                when="edit-purchase"
                title="Editar compra"
                recordKey="purchase"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PurchaseCreateForm {...props} onCancel={onClose} />}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.purchases.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
