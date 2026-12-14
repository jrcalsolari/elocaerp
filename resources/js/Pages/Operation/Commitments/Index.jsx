import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import TableRowActions from '@/Components/TableRowActions';
import {
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import CommitmentDerivedFlag from '@/Pages/Operation/Commitments/Partials/CommitmentDerivedFlag';
import CommitmentKanbanCard from '@/Pages/Operation/Commitments/Partials/CommitmentKanbanCard';
import CommitmentShowPanel from '@/Pages/Operation/Commitments/Partials/CommitmentShowPanel';
import { logisticsScreenItems, logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import {
    commitmentTypeLabels,
    operationalCommitmentStatusLabels,
    operationalCommitmentStatusTones,
} from '@/config/constants';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { formatProductLabel } from '@/utils/productLabel';
import { formatQty } from '@/utils/quantity';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'summary', 'tqlSchema', 'fieldLabels', 'modalProps', 'kanban'];

function periodLabel(row) {
    const start = formatDate(row.start_date);
    const end = row.end_date ? formatDate(row.end_date) : 'em aberto';

    return `${start} — ${end}`;
}

function productLabel(row) {
    return formatProductLabel(row.product ?? row.asset?.product, '—');
}

function assetLabel(row) {
    if (!row.asset) {
        return '—';
    }

    return [row.asset.serial_number, row.asset.asset_tag].filter(Boolean).join(' · ') || '—';
}

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    kanban = null,
    exportConfig = null,
    dashboard = null,
}) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);

    const columns = useMemo(
        () => [
            {
                key: 'document',
                label: 'Locação',
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('show', row.id)}>
                        {row.document?.number || '—'}
                    </ListRecordLink>
                ),
            },
            {
                key: 'product',
                label: 'Produto',
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('show', row.id)}>
                        {productLabel(row)}
                    </ListRecordLink>
                ),
            },
            {
                key: 'start_date',
                label: 'Período',
                sortable: true,
                render: (row) => periodLabel(row),
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <span className="inline-flex flex-wrap items-center gap-1">
                        <StatusBadge
                            entityType="commercial_document"
                            value={row.status}
                            labels={operationalCommitmentStatusLabels}
                            tones={operationalCommitmentStatusTones}
                        />
                        <CommitmentDerivedFlag row={row} />
                    </span>
                ),
            },
            {
                key: 'commitment_type',
                label: 'Tipo',
                sortable: true,
                render: (row) => commitmentTypeLabels[row.commitment_type] ?? row.commitment_type,
            },
            {
                key: 'asset',
                label: 'Bem',
                defaultVisible: false,
                render: (row) => assetLabel(row),
            },
            {
                key: 'quantity',
                label: 'Quantidade',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatQty(row.quantity),
            },
            {
                key: 'customer',
                label: 'Cliente',
                defaultVisible: false,
                render: (row) => row.document?.customer?.partner?.name || '—',
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            {
                key: 'actions',
                label: '',
                render: (row) => (
                    <TableRowActions
                        extraActions={[
                            {
                                key: 'show',
                                icon: 'eye',
                                label: 'Detalhe',
                                onClick: () => openModal('show', row.id),
                            },
                        ]}
                    />
                ),
            },
        ],
        [openModal],
    );

    const showModalProps = modal?.type === 'show' ? modalProps : null;
    const showTitle = showModalProps?.record
        ? `${commitmentTypeLabels[showModalProps.record.commitment_type] ?? 'Reserva'} · ${productLabel(showModalProps.record)}`
        : 'Reserva';

    const cardActions = (row) => [
        {
            key: 'show',
            icon: 'eye',
            label: 'Detalhe',
            onClick: () => openModal('show', row.id),
        },
    ];

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Reservas"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar locação, produto ou bem..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-commitments"
                kanban={kanban}
                kanbanEnabled
                renderCard={(row) => <CommitmentKanbanCard row={row} />}
                cardActions={cardActions}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={logisticsScreenItems('operation.commitments.index')}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                emptyTitle="Nenhuma reserva"
                emptyDescription="Compromissos surgem ao confirmar locações. Não há cadastro avulso — use Disponibilidade e Locações."
            />

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showTitle}
                size="fullscreen"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => (
                    <div className="mx-auto w-full max-w-5xl">
                        <CommitmentShowPanel {...props} />
                    </div>
                )}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.commitments.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
