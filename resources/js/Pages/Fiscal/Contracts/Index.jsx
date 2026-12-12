import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import { ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import ContractShowPanel from '@/Pages/Fiscal/Contracts/Partials/ContractShowPanel';
import { commercialDocumentStatusLabels, commercialDocumentStatusTones, commercialDocumentTypeLabels } from '@/config/constants';
import { formatDate, formatDateTime, isCalendarDateBefore } from '@/utils/datetime';
import { useMemo } from 'react';
import { formatMoney } from '@/utils/money';
import { fiscalScreenItems } from '@/Pages/Fiscal/Partials/FiscalScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'kanban'];

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const showProps = modal?.type === 'show' ? modalProps : null;

    const columns = useMemo(() => [
        {
            key: 'number',
            label: 'Contrato',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openModal('show', row.id)}>
                    {row.number || `#${row.id}`}
                </ListRecordLink>
            ),
        },
        { key: 'type', label: 'Tipo', render: (row) => commercialDocumentTypeLabels[row.type] ?? row.type },
        { key: 'status', label: 'Situação', sortable: true, render: (row) => (
            <StatusBadge entityType="rental" value={row.status} labels={commercialDocumentStatusLabels} tones={commercialDocumentStatusTones} />
        ) },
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
        { key: 'total', money: true, label: 'Valor', sortable: true, render: (row) => formatMoney(row.total) },
        {
            key: 'issue_date',
            label: 'Emissão',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDate(row.issue_date),
        },
        {
            key: 'start_date',
            label: 'Início',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDate(row.start_date),
        },
        {
            key: 'end_date',
            label: 'Fim',
            sortable: true,
            render: (row) => {
                const late = row.status === 'active' && isCalendarDateBefore(row.end_date);

                return (
                    <span
                        className={late ? 'font-medium text-rose-700 dark:text-rose-300' : undefined}
                        title={late ? 'Fim vencido' : undefined}
                    >
                        {formatDate(row.end_date)}
                    </span>
                );
            },
        },
        {
            key: 'valid_until',
            label: 'Validade',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDate(row.valid_until),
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
    ], [openModal]);

    const showTitle = showProps?.contract?.number
        || (showProps?.contract?.id ? `Contrato #${showProps.contract.id}` : 'Contrato');

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Contratos"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-fiscal-contracts"
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="contract"
                kanbanAmountKey="total"
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={fiscalScreenItems('fiscal.contracts.index')}
                emptyTitle="Nenhum contrato"
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
            />

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showProps}
                title={showTitle}
                recordKey="contract"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props) => <ContractShowPanel {...props} />}
            </ListModalOverlay>
            <CommercialDocumentListAssistant
                route="fiscal.contracts.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
