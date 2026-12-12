import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import DefaultKanbanCardBody, { KanbanMetaChip } from '@/Components/Kanban/DefaultKanbanCardBody';
import { documentPartyName, slaStateFromDetails } from '@/Components/Kanban/kanbanCardMeta';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import Icon from '@/Components/Icon';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import {
    slaStateLabels,
    slaStateTones,
    ticketCategoryLabels,
    ticketPriorityLabels,
    ticketStatusLabels,
    ticketStatusTones,
} from '@/config/constants';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo } from 'react';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { TicketCreateForm } from '@/Pages/Operation/Tickets/Partials/TicketCreateForm';
import TicketShowPanel from '@/Pages/Operation/Tickets/Partials/TicketShowPanel';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'stats', 'createFormProps', 'modalProps', 'kanban'];

function customerName(row) {
    const party = row.parties?.find((p) => p.role === 'customer' || p.role === 'client');
    return party?.partner?.name ?? '—';
}

function TicketKanbanCard({ row }) {
    const sla = row.sla_state ?? slaStateFromDetails(row.ticket_details);
    const priority = row.ticket_details?.priority;

    return (
        <DefaultKanbanCardBody
            row={row}
            amountKey={false}
            subtitle={documentPartyName(row)}
            when={formatDateTime(row.created_at)}
            badge={
                sla === 'at_risk' || sla === 'breached' ? (
                    <span className={`rounded-full px-1.5 py-0.5 text-[10px] font-semibold ${
                        sla === 'breached'
                            ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-300'
                            : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200'
                    }`}>
                        {sla === 'breached' ? 'Violado' : 'Em risco'}
                    </span>
                ) : null
            }
        >
            <div className="mt-2 flex flex-wrap gap-1.5">
                {priority && (
                    <KanbanMetaChip>{ticketPriorityLabels[priority] ?? priority}</KanbanMetaChip>
                )}
                <KanbanMetaChip>{ticketCategoryLabels[row.ticket_details?.category] ?? 'Sem categoria'}</KanbanMetaChip>
            </div>
        </DefaultKanbanCardBody>
    );
}

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    createFormProps,
    modalProps = null,
    kanban = null,
    dashboard = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;
    const rows = useMemo(() => {
        const tableRows = items?.data ?? [];
        if (tableRows.length) {
            return tableRows;
        }

        return (kanban?.columns ?? []).flatMap((column) => column.items ?? []);
    }, [items, kanban]);

    const handleTicketUpdated = useCallback(() => {
        if (filters.view === 'kanban') {
            return;
        }

        reloadListData(filters, [...listOnly, 'dashboard']);
    }, [filters]);

    useTenantChannel(filters.view !== 'kanban' ? 'tickets' : null, '.ticket.updated', handleTicketUpdated);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCancelListPage({
        rows,
        cancelRoute: (id) => route('operation.tickets.cancel', id),
        bulkCancelRoute: route('operation.tickets.bulk-cancel'),
        entityLabel: 'chamado',
        cancelRowLabel: 'Cancelar chamado',
        bulkCancelLabel: 'Cancelar chamados',
        canCancelRow: (row) => row.status !== 'cancelled' && row.status !== 'closed',
        extraActions: (row) => [
            {
                key: 'show',
                icon: 'eye',
                label: 'Ver chamado',
                onClick: () => openModal('show', row.id),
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
                    <span className="inline-flex items-center gap-2">
                        <ListRecordLink onClick={() => openModal('show', row.id)}>
                            {row.number || `#${row.id}`}
                        </ListRecordLink>
                        {(row.opening_attachments_count ?? 0) > 0 && (
                            <Icon name="paperclip" className="text-gray-400" />
                        )}
                    </span>
                ),
            },
            { key: 'partner', label: 'Cliente', render: (row) => customerName(row) },
            { key: 'branch', label: 'Filial', render: (row) => row.branch?.name ?? '—' },
            { key: 'parent', label: 'Contrato', render: (row) => row.parent?.number ?? '—' },
            {
                key: 'asset',
                label: 'Equipamento',
                render: (row) => row.asset?.asset_tag ?? row.asset?.serial_number ?? '—',
            },
            {
                key: 'category',
                label: 'Categoria',
                render: (row) => ticketCategoryLabels[row.ticket_details?.category] ?? '—',
            },
            {
                key: 'priority',
                label: 'Prioridade',
                render: (row) => ticketPriorityLabels[row.ticket_details?.priority] ?? '—',
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge entityType="ticket" value={row.status} labels={ticketStatusLabels} tones={ticketStatusTones} />
                ),
            },
            {
                key: 'sla',
                label: 'SLA',
                render: (row) => {
                    const sla = row.sla_state ?? slaStateFromDetails(row.ticket_details);

                    if (!sla) {
                        return '—';
                    }

                    return (
                        <StatusBadge
                            value={sla}
                            labels={slaStateLabels}
                            tones={slaStateTones}
                        />
                    );
                },
            },
            {
                key: 'created_at',
                label: 'Aberto em',
                sortable: true,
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
                title="Chamados"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar número ou observações..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-tickets"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="ticket"
                renderCard={(row) => <TicketKanbanCard row={row} />}
                cardActions={cardActionsFor}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                moreActions={[
                    { key: 'sla-policies', route: 'settings.sla-policies.index', icon: 'clock', label: 'Políticas de SLA', section: 'Ir para' },
                ]}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo chamado</ListModalOpenButton>}
                emptyTitle="Nenhum chamado"
                emptyDescription="Registre demandas de clientes e acompanhe SLA e ocorrências."
                emptyActionLabel="Novo chamado"
                onEmptyAction={openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={activeCreateProps}
                title="Novo chamado"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <TicketCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showModalProps?.ticket?.number || 'Chamado'}
                size="fullscreen"
                recordKey="ticket"
                onClose={closeModal}
            >
                {(props, onClose) => <TicketShowPanel {...props} onClose={onClose} />}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.tickets.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}

