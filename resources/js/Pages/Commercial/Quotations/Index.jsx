import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDate, formatDateTime, isCalendarDateBefore } from '@/utils/datetime';
import StatusBadge from '@/Components/StatusBadge';
import ListRecordLink from '@/Components/ListRecordLink';
import { ListEditModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { QuotationCreateForm } from '@/Pages/Commercial/Documents/Partials/QuotationCreateForm';
import QuotationConvertForm from '@/Pages/Commercial/Documents/Partials/QuotationConvertForm';
import QuotationShowPanel from '@/Pages/Commercial/Documents/Partials/QuotationShowPanel';
import { commercialScreenItems } from '@/Pages/Commercial/Partials/CommercialScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useCallback, useMemo, useRef } from 'react';
import { formatMoney } from '@/utils/money';
import { salesChannelListName, salespersonListName } from '@/utils/listColumns';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'documentFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const canEditQuotation = (row) => row.status === 'draft';

export default function Index({ items, filters, tqlSchema, fieldLabels, documentFormProps, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { open: openPrintPreview } = usePrintPreview();
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const showQuotationModalPropsRef = useRef(null);

    if (modal?.type === 'show-quotation' && modalProps) {
        showQuotationModalPropsRef.current = modalProps;
    }

    if (modal?.type !== 'show-quotation') {
        showQuotationModalPropsRef.current = null;
    }

    const activeCreateModalProps = modal?.type === 'quotation' ? documentFormProps : modalProps;
    const editQuotationModalProps = modal?.type === 'edit-quotation' ? modalProps : null;
    const showQuotationModalProps = modal?.type === 'show-quotation'
        ? (modalProps ?? showQuotationModalPropsRef.current)
        : null;
    const convertQuotationModalProps = modal?.type === 'convert-quotation' ? modalProps : null;
    const duplicateQuotationModalProps = modal?.type === 'duplicate' ? modalProps : null;

    const handleEditQuotation = useCallback((row) => {
        openModal('edit-quotation', row.id);
    }, [openModal]);

    const handleShowQuotation = useCallback((row) => {
        openModal('show-quotation', row.id);
    }, [openModal]);

    const handleConvertQuotation = useCallback((row) => {
        openModal('convert-quotation', row.id);
    }, [openModal]);

    const handleDuplicateQuotation = useCallback((row) => {
        openModal('duplicate', row.id);
    }, [openModal]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        entityLabel: 'orçamento',
        canCancelRow: (row) => row.status !== 'cancelled' && row.status !== 'completed',
        onEdit: handleEditQuotation,
        canEditRow: canEditQuotation,
        extraActions: (row) => {
            const actions = [
                {
                    key: 'show-quotation',
                    icon: 'eye',
                    label: 'Ver orçamento',
                    onClick: () => handleShowQuotation(row),
                },
            ];

            if (row.status !== 'cancelled' && row.status !== 'completed') {
                actions.push({
                    key: 'convert',
                    icon: 'shuffle',
                    label: 'Converter',
                    onClick: () => handleConvertQuotation(row),
                });
            }

            return actions;
        },
        menuActions: (row) => [
            {
                key: 'duplicate',
                icon: 'copy',
                label: 'Duplicar',
                onClick: () => handleDuplicateQuotation(row),
            },
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `Orçamento — ${row.number ?? row.id}`,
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
                    <ListRecordLink onClick={() => handleShowQuotation(row)}>
                        {row.number || '—'}
                    </ListRecordLink>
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
                defaultVisible: false,
                render: (row) => salespersonListName(row) ?? '—',
            },
            {
                key: 'sales_channel',
                label: 'Canal',
                defaultVisible: false,
                render: (row) => salesChannelListName(row) ?? '—',
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge
                        entityType="quotation"
                        value={row.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                    />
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
                render: (row) => formatDate(row.issue_date),
            },
            {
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
            {
                key: 'updated_at',
                label: 'Atualizado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.updated_at),
            },
            actionsColumn,
        ],
        [actionsColumn, handleShowQuotation],
    );

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Orçamentos"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou cliente..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-commercial-quotations"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="quotation"
                kanbanAmountKey="total"
                cardActions={cardActionsFor}
                onCardClick={handleShowQuotation}
                onRowClick={handleShowQuotation}
                moreActions={commercialScreenItems('commercial.quotations.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={() => openModal('quotation')}>
                            Novo orçamento
                        </ListModalOpenButton>
                    </>
                )}
                emptyTitle={filters.search ? `Nenhum resultado para “${filters.search}”` : 'Nenhum orçamento'}
                emptyDescription={filters.search
                    ? 'Tente outro termo ou limpe a busca.'
                    : 'Monte o orçamento com itens de venda e locação. Um clique converte no pedido e/ou na locação.'}
                emptyActionLabel={filters.search ? null : 'Novo orçamento'}
                onEmptyAction={filters.search ? undefined : () => openModal('quotation')}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListModalOverlay
                modal={modal}
                modalProps={activeCreateModalProps}
                when="quotation"
                title="Novo orçamento"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <QuotationCreateForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                modalProps={duplicateQuotationModalProps}
                when="duplicate"
                title="Duplicar orçamento"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <QuotationCreateForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editQuotationModalProps}
                when="edit-quotation"
                title="Editar orçamento"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <QuotationCreateForm {...props} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                modalProps={showQuotationModalProps}
                when="show-quotation"
                title={showQuotationModalProps?.quotation?.number || 'Orçamento'}
                size="fullscreen"
                recordKey="quotation"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <QuotationShowPanel
                        {...props}
                        onClose={onClose}
                        onEdit={(row) => handleEditQuotation(row)}
                        onConvert={(row) => handleConvertQuotation(row)}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal}
                modalProps={convertQuotationModalProps}
                when="convert-quotation"
                title="Converter orçamento"
                size="xl"
                recordKey="quotation"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <QuotationConvertForm {...props} onCancel={onClose} />
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="commercial.quotations.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
