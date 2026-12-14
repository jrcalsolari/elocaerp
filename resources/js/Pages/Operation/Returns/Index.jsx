import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDate, formatDateTime } from '@/utils/datetime';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import { SaleReturnCreateForm } from '@/Pages/Operation/Returns/Partials/SaleReturnCreateForm';
import SaleReturnShowPanel from '@/Pages/Operation/Returns/Partials/SaleReturnShowPanel';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    saleReturnTypeLabels,
} from '@/config/constants';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { useMemo } from 'react';
import { formatMoney } from '@/utils/money';
import { commercialScreenItems } from '@/Pages/Commercial/Partials/CommercialScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'createFormProps', 'modalProps', 'kanban'];

export default function Index({ items, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { open: openPrintPreview } = usePrintPreview();
    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;

    // QA2-COM-063: devolução com efeito se cancela com motivo (estorna estoque e títulos); só o rascunho se exclui.
    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('commercial.documents.cancel', id),
        bulkCancelRoute: route('commercial.documents.bulk-cancel'),
        bulkCancelPrompt: documentCancelReasonPrompt,
        cancelPrompt: documentCancelReasonPrompt,
        destroyRoute: (id) => route('operation.returns.destroy', id),
        entityLabel: 'devolução',
        cancelRowLabel: 'Cancelar devolução',
        bulkCancelLabel: 'Cancelar selecionadas',
        canCancelRow: (row) => !['cancelled', 'draft'].includes(row.status),
        canDeleteRow: (row) => row.status === 'draft',
        extraActions: (row) => [
            {
                key: 'show',
                icon: 'eye',
                label: 'Visualizar',
                onClick: () => openModal('show', row.id),
            },
            {
                key: 'print',
                icon: 'print',
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('commercial.documents.print', row.id),
                    `Devolução — ${row.number ?? row.id}`,
                ),
            },
        ],
    });

    const columns = useMemo(
        () => [
            {
                key: 'number',
                label: 'Código',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('show', row.id)}>
                        {row.number ?? '—'}
                    </ListRecordLink>
                ),
            },
            {
                key: 'order',
                label: 'Pedido',
                render: (row) => {
                    const metadata = row.metadata ?? {};

                    if (metadata.is_exchange && metadata.exchange_sale_number) {
                        return metadata.exchange_sale_number;
                    }

                    return row.parent?.number ?? '—';
                },
            },
            {
                key: 'customer',
                label: 'Cliente',
                render: (row) =>
                    row.parties?.find((party) => party.role === 'customer' || party.role === 'client')?.partner?.name ?? '—',
            },
            {
                key: 'type',
                label: 'Tipo',
                render: (row) => saleReturnTypeLabels[row.metadata?.is_exchange ? 'exchange' : 'return'],
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge entityType="sale" value={row.status} labels={commercialDocumentStatusLabels} tones={commercialDocumentStatusTones} />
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
                key: 'issue_date',
                label: 'Devolvido em',
                sortable: true,
                render: (row) => formatDate(row.issue_date),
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

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Trocas e devoluções"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou observações..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-sale-returns"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="sale"
                kanbanAmountKey="total"
                cardActions={cardActionsFor}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={commercialScreenItems('operation.returns.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={openCreate}>Nova devolução</ListModalOpenButton>
                    </>
                )}
                emptyTitle="Nenhuma devolução"
                emptyDescription="Registre devoluções e trocas de vendas de produtos."
                emptyActionLabel="Nova devolução"
                onEmptyAction={openCreate}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={activeCreateProps}
                title="Trocas e devoluções"
                routeName="operation.returns.index"
                size="auto"
                onClose={closeModal}
            >
                {(props, onClose) => <SaleReturnCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showModalProps?.record?.number
                    ? `Devolução — ${showModalProps.record.number}`
                    : 'Devolução'}
                routeName="operation.returns.index"
                size="auto"
                recordKey="record"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <SaleReturnShowPanel
                        record={props.record}
                        exchangeSale={props.exchangeSale}
                        saleNfe={props.saleNfe}
                        onClose={onClose}
                    />
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.returns.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
