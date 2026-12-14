import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDateTime } from '@/utils/datetime';
import ListRecordLink from '@/Components/ListRecordLink';
import { ListCreateModalOverlay, ListEditModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { SaleCreateForm } from '@/Pages/Operation/Sales/Partials/SaleCreateForm';
import SaleShowPanel from '@/Pages/Operation/Sales/Partials/SaleShowPanel';
import { openSaleReturnCreate } from '@/Pages/Operation/Returns/openSaleReturnCreate';
import { commercialScreenItems } from '@/Pages/Commercial/Partials/CommercialScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { router } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';
import { commercialPipelineColumns } from '@/config/commercialDocumentListColumns';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { useFiscalDocumentActions } from '@/hooks/useFiscalDocumentActions';
import { saleFiscalMenuItems } from '@/utils/saleFiscalMenu';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const canEditSale = (row) => row.status === 'draft';

export default function Index({ items, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const confirm = useConfirm();
    const { buildMenuItems } = useFiscalDocumentActions({ preserveScroll: true });
    const openCreate = () => openModal('create');
    const activeCreateModalProps = modal?.type === 'create' ? createFormProps : modalProps;
    const showModalProps = modal?.type === 'show-sale' ? modalProps : null;
    const duplicateSaleModalProps = modal?.type === 'duplicate' ? modalProps : null;
    const editSaleModalProps = modal?.type === 'edit-sale' ? modalProps : null;

    const handleShowSale = useCallback((row) => openModal('show-sale', row.id), [openModal]);
    const handleDuplicateSale = useCallback((row) => openModal('duplicate', row.id), [openModal]);
    const handleEditSale = useCallback((row) => openModal('edit-sale', row.id), [openModal]);

    const handleReopenForEdit = useCallback(async (row) => {
        const accepted = await confirm({
            title: 'Reabrir pedido para edição?',
            message: [
                `Venda ${row.number ?? ''}: o pedido voltará para rascunho.`,
                'Títulos em aberto sem baixa serão cancelados; a NF-e ainda não foi autorizada.',
                '',
                'Depois você pode ajustar itens, cliente e valores antes de faturar.',
            ].join('\n'),
            confirmLabel: 'Reabrir',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.sales.reopen', row.id), {}, {
            preserveScroll: true,
            onSuccess: () => handleEditSale(row),
        });
    }, [confirm, handleEditSale]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        bulkCancelPrompt: documentCancelReasonPrompt,
        cancelPrompt: documentCancelReasonPrompt,
        entityLabel: 'venda',
        canCancelRow: (row) => row.status !== 'cancelled' && row.status !== 'completed',
        onEdit: handleEditSale,
        canEditRow: canEditSale,
        extraActions: (row) => [
            {
                key: 'show-sale',
                icon: 'eye',
                label: 'Ver venda',
                onClick: () => handleShowSale(row),
            },
        ],
        menuActions: (row) => [
            ...(row.status === 'draft' ? [{
                key: 'duplicate',
                icon: 'copy',
                label: 'Duplicar',
                onClick: () => handleDuplicateSale(row),
            }] : []),
            {
                key: 'print-sale',
                icon: 'print',
                label: 'Imprimir pedido',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `Venda — ${row.number ?? row.id}`,
                ),
            },
            ...saleFiscalMenuItems(row, buildMenuItems),
            ...(row.status !== 'cancelled' ? [
                {
                    key: 'nfe-danfe',
                    icon: 'file-pdf',
                    label: row.nfe_authorized ? 'DANFE autorizada' : 'Pré-NF-e',
                    onClick: () => openPrintPreview(
                        absoluteRoute('operation.sales.nfe.danfe', row.id),
                        row.nfe_authorized
                            ? `DANFE — ${row.number ?? row.id}`
                            : `Pré-NF-e — ${row.number ?? row.id}`,
                    ),
                },
                {
                    key: 'nfe-xml',
                    icon: 'file-code',
                    label: row.nfe_authorized ? 'XML autorizado' : 'Baixar XML',
                    onClick: () => {
                        const link = document.createElement('a');
                        link.href = absoluteRoute('operation.sales.nfe.download', row.id);
                        link.rel = 'noopener';
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                    },
                },
            ] : []),
            ...(row.can_reopen_for_edit ? [{
                key: 'reopen-sale',
                icon: 'pen-to-square',
                label: 'Reabrir para editar',
                onClick: () => handleReopenForEdit(row),
            }] : []),
            ...(row.can_generate_return ? [{
                key: 'create-return',
                icon: 'rotate-left',
                label: 'Gerar devolução',
                onClick: () => openSaleReturnCreate(row.id),
            }] : []),
            ...(row.status !== 'cancelled' && (row.status !== 'completed' || ((row.nfe_rejected || row.nfe_cancelled) && !row.nfe_authorized))
                ? [{
                    key: 'bill-sale',
                    icon: 'file-invoice-dollar',
                    label: row.nfe_rejected && !row.nfe_authorized
                        ? 'Reenviar NF-e'
                        : row.nfe_cancelled && !row.nfe_authorized
                          ? 'Faturar novamente'
                          : 'Faturar venda',
                    onClick: async () => {
                        const resendRejected = Boolean(row.nfe_rejected) && !row.nfe_authorized;
                        const refiscalize = Boolean(row.nfe_cancelled) && !row.nfe_authorized;
                        const accepted = await confirm({
                            title: resendRejected ? 'Reenviar NF-e?' : refiscalize ? 'Faturar novamente?' : 'Faturar venda?',
                            message: resendRejected
                                ? `Venda ${row.number ?? ''}: a NF-e rejeitada será reenviada. Os títulos já lançados permanecem.`
                                : refiscalize
                                  ? `Venda ${row.number ?? ''}: será gerada uma nova NF-e e relançado o financeiro (após o cancelamento fiscal anterior).`
                                  : `Venda ${row.number ?? ''}: aprovar (se necessário), gerar financeiro e transmitir NF-e.`,
                            confirmLabel: resendRejected ? 'Reenviar' : 'Faturar',
                            cancelLabel: 'Voltar',
                            variant: 'primary',
                        });
                        if (!accepted) {
                            return;
                        }
                        router.post(route('operation.sales.bill', row.id), {}, {
                            preserveScroll: true,
                            onError: () => {
                                if (modal?.type === 'show-sale' && String(modal.recordId) === String(row.id)) {
                                    reloadModalProps({ _modal: 'show-sale', _record: row.id }, ['modalProps']);
                                }
                            },
                        });
                    },
                }]
                : []),
        ],
    });

    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Número',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => handleShowSale(row)}>
                        {row.number || '—'}
                    </ListRecordLink>
                ),
            },
            ...commercialPipelineColumns({ entityType: 'sale', formatDateTime }),
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
        ],
        [handleShowSale, formatDateTime],
    );

    const displayColumns = useMemo(() => [...columns, actionsColumn], [actionsColumn, columns]);

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Vendas"
                columns={displayColumns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou cliente..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-sales-v3"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="sale"
                kanbanAmountKey="total"
                cardActions={cardActionsFor}
                onCardClick={handleShowSale}
                onRowClick={handleShowSale}
                moreActions={commercialScreenItems('operation.sales.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={openCreate}>
                            Nova venda
                        </ListModalOpenButton>
                    </>
                )}
                emptyTitle="Nenhuma venda"
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListCreateModalOverlay
                modal={modal?.type === 'create' ? modal : null}
                modalProps={activeCreateModalProps}
                title="Nova venda"
                onClose={closeModal}
            >
                {(props, onClose) => <SaleCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editSaleModalProps}
                when="edit-sale"
                title="Editar venda"
                onClose={closeModal}
            >
                {(props, onClose) => <SaleCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'duplicate' ? modal : null}
                modalProps={duplicateSaleModalProps}
                when="duplicate"
                title="Duplicar venda"
                onClose={closeModal}
            >
                {(props, onClose) => <SaleCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-sale' ? modal : null}
                modalProps={showModalProps}
                when="show-sale"
                title="Detalhe da venda"
                recordKey="sale"
                onClose={closeModal}
            >
                {(props, onClose) => <SaleShowPanel {...props} onClose={onClose} />}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.sales.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
