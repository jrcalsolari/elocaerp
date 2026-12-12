import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import { ListCreateModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { PurchaseQuoteCreateForm } from '@/Pages/Operation/PurchaseQuotes/Partials/PurchaseQuoteCreateForm';
import PurchaseQuoteComparePanel from '@/Pages/Operation/PurchaseQuotes/Partials/PurchaseQuoteComparePanel';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { useCallback, useMemo } from 'react';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban', 'summary', 'valueSummary'];

const isQuoteLocked = (row) => row.status === 'cancelled' || row.status === 'completed';

const columns = [
    {
        key: 'issue_date',
        label: 'Data',
        sortable: true,
        render: (row) => formatDate(row.issue_date),
    },
    {
        key: 'valid_until',
        label: 'Entrega',
        sortable: true,
        render: (row) => formatDate(row.valid_until),
    },
    {
        key: 'suppliers',
        label: 'Fornecedores',
        render: (row) => row.parties
            ?.filter((party) => party.role === 'supplier')
            .map((party) => party.partner?.name)
            .filter(Boolean)
            .join(', ') || '—',
    },
    {
        key: 'status',
        label: 'Situação',
        sortable: true,
        render: (row) => (
            <StatusBadge entityType="purchase_quote" value={row.status} labels={commercialDocumentStatusLabels} tones={commercialDocumentStatusTones} />
        ),
    },
    { key: 'total', money: true, label: 'Total cotado', sortable: true, render: (row) => (
        row.quoted_total != null && Number(row.quoted_total) > 0 ? formatMoney(row.quoted_total) : '—'
    ) },
];

export default function Index({ items, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, valueSummary = null, kanban = null, exportConfig = null, dashboard = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const openCreate = () => openModal('create');
    const showModalProps = modal?.type === 'show-quote' ? modalProps : null;

    const handleShowQuote = useCallback((row) => openModal('show-quote', row.id), [openModal]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        entityLabel: 'cotação',
        canCancelRow: (row) => !isQuoteLocked(row),
        extraActions: (row) => [
            {
                key: 'show-quote',
                icon: 'eye',
                label: 'Comparativo',
                onClick: () => handleShowQuote(row),
            },
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `Cotação — ${row.number ?? row.id}`,
                ),
            },
        ],
    });

    const displayColumns = useMemo(() => [
        {
            key: 'number',
            label: 'Número',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => handleShowQuote(row)}>
                    {row.number || '—'}
                </ListRecordLink>
            ),
        },
        ...columns,
        actionsColumn,
    ], [actionsColumn, handleShowQuote]);

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Cotações de compra"
                columns={displayColumns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-purchase-quotes"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="purchase_quote"
                kanbanAmountKey="quoted_total"
                cardActions={cardActionsFor}
                onCardClick={handleShowQuote}
                onRowClick={handleShowQuote}
                moreActions={[
                    { key: 'purchases', route: 'operation.purchases.index', icon: 'cart-shopping', label: 'Compras', section: 'Ir para' },
                ]}
                headerActions={(
                    <ListModalOpenButton onClick={openCreate}>
                        Nova cotação
                    </ListModalOpenButton>
                )}
                emptyTitle="Nenhuma cotação de compra"
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListCreateModalOverlay
                modal={modal?.type === 'create' ? modal : null}
                modalProps={createFormProps}
                title="Nova cotação de compra"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PurchaseQuoteCreateForm {...props} onCancel={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-quote' ? modal : null}
                modalProps={showModalProps}
                when="show-quote"
                title="Comparativo de cotação"
                recordKey="quote"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PurchaseQuoteComparePanel {...props} onClose={onClose} />}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.purchase-quotes.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
