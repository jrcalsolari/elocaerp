import PriceTableListAssistant from '@/Components/Ai/PriceTableListAssistant';
import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import { priceTablePurposeLabels } from '@/config/constants';
import { formatDate, formatDateTime } from '@/utils/datetime';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import { PriceTableForm } from '@/Pages/Commercial/PriceTables/Partials/PriceTableForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useMemo } from 'react';

const validityBadges = {
    current: { label: 'Vigente', className: 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-800' },
    expired: { label: 'Vencida', className: 'bg-rose-50 text-rose-700 ring-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:ring-rose-800' },
    upcoming: { label: 'Futura', className: 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-800' },
};

function ValidityBadge({ status }) {
    const badge = validityBadges[status];

    if (!badge) {
        return '—';
    }

    return (
        <span className={`inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ${badge.className}`}>
            {badge.label}
        </span>
    );
}

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps'];

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const searching = Boolean(filters.search);
    const search = filters.search ?? '';
    const tql = filters.tql ?? '';

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: (id) => route('commercial.price-tables.destroy', id),
        bulkDestroyRoute: route('commercial.price-tables.bulk-destroy'),
        entityLabel: 'tabela de preço',
    });

    const columns = useMemo(
        () => [
            {
                key: 'name',
                label: 'Nome',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>
                ),
            },
            {
                key: 'purpose',
                label: 'Tipo',
                sortable: true,
                render: (row) => priceTablePurposeLabels[row.purpose] ?? row.purpose ?? '—',
            },
            {
                key: 'is_default',
                label: 'Padrão',
                sortable: true,
                render: (row) => (row.is_default ? 'Sim' : '—'),
            },
            { key: 'currency', label: 'Moeda', sortable: true },
            { key: 'valid_from', label: 'Válida de', sortable: true, render: (row) => formatDate(row.valid_from) },
            { key: 'valid_until', label: 'Válida até', render: (row) => formatDate(row.valid_until) },
            {
                key: 'validity_status',
                label: 'Vigência',
                render: (row) => <ValidityBadge status={row.validity_status} />,
            },
            {
                key: 'active',
                label: 'Ativa',
                sortable: true,
                render: (row) => (row.active ? 'Sim' : 'Não'),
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

    const createModalProps = { record: null };
    const editModalProps = modal?.type === 'edit' ? modalProps : null;

    return (
        <>
            <ModuleListPage
                title="Tabelas de preço"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-price-tables"
                exportConfig={exportConfig}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova tabela</ListModalOpenButton>}
                emptyTitle={searching ? `Nenhum resultado para “${filters.search}”` : 'Nenhuma tabela de preço'}
                emptyDescription={searching
                    ? 'Tente outro termo ou limpe a busca.'
                    : 'Cadastre tabelas de venda ou locação por produto.'}
                emptyActionLabel={searching ? null : 'Nova tabela'}
                onEmptyAction={searching ? undefined : openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title="Nova tabela de preço"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PriceTableForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar tabela de preço"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <PriceTableForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <PriceTableListAssistant
                columnStorageKey="list-columns-price-tables"
                tableColumns={columns}
                search={search}
                tql={tql}
                onReloadList={() => reloadListData(
                    { search, tql, page: filters.page ?? 1 },
                    listOnly,
                )}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
