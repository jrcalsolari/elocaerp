import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import OperationNatureForm from '@/Pages/Fiscal/OperationNatures/Partials/OperationNatureForm';
import OperationNatureListAssistant from '@/Components/Ai/OperationNatureListAssistant';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { operationNatureDirectionLabels, operationNaturePatternLabels } from '@/config/constants';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({ operationNatures, filters, taxGroups, cfopCodes = [], tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['operationNatures', 'filters', 'modalProps', 'taxGroups']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: operationNatures?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.operation-natures.destroy', id),
        bulkDestroyRoute: route('fiscal.operation-natures.bulk-destroy'),
        entityLabel: 'natureza',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'pattern', label: 'Padrão', sortable: true, labels: operationNaturePatternLabels },
            { key: 'direction', label: 'Direção', defaultVisible: false, labels: operationNatureDirectionLabels },
            { key: 'tax_group', label: 'Tributação', render: (row) => row.tax_group?.name ?? '—' },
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
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { taxGroups, cfopCodes };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Naturezas de operação" />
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
                        storageKey="list-columns-operation-natures"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Nova natureza</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={operationNatures} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'file-invoice', title: 'Nenhuma natureza cadastrada', message: 'Defina naturezas para operações fiscais.', actionLabel: 'Nova natureza', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { ...formProps, record: null }} title="Nova natureza de operação" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <OperationNatureForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar natureza de operação" size="fullscreen" onClose={closeModal}>
                {(props, onClose) => <OperationNatureForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <OperationNatureListAssistant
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
