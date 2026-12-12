import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import ListRecordLink from '@/Components/ListRecordLink';
import { filterColumns } from '@/Components/ListPageToolbar';
import TaxGroupRulesForm from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupRulesForm';
import TaxGroupListAssistant from '@/Components/Ai/TaxGroupListAssistant';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({ taxGroups, filters, tqlSchema, fieldLabels, createFormProps, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['taxGroups', 'filters', 'modalProps']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: taxGroups?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.tax-groups.destroy', id),
        bulkDestroyRoute: route('fiscal.tax-groups.bulk-destroy'),
        entityLabel: 'grupo tributário',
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
            { key: 'description', label: 'Descrição', defaultVisible: false, render: (row) => row.description || '—' },
            { key: 'is_default', label: 'Padrão', render: (row) => (row.is_default ? 'Sim' : '—') },
            {
                key: 'active',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <span className={`rounded-full px-2 py-0.5 text-xs ${row.active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'}`}>
                        {row.active ? 'Ativo' : 'Inativo'}
                    </span>
                ),
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) =>
                    formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, openModal],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);
    const editTitle = modalProps?.taxGroup?.name ?? modalProps?.record?.name ?? 'Editar tributação';

    return (
        <>
            <Head title="Grupos tributários" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-tax-groups"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo grupo</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={taxGroups} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'percent', title: 'Nenhum grupo tributário', message: 'Cadastre grupos para vincular produtos e naturezas.', actionLabel: 'Novo grupo', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createFormProps ?? { record: null }}
                title="Novo grupo tributário"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <TaxGroupRulesForm {...props} onCancel={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={modalProps}
                title={editTitle}
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <TaxGroupRulesForm {...props} onCancel={onClose} />}
            </ListEditModalOverlay>

            <TaxGroupListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
