import PdvScaleListAssistant from '@/Components/Ai/PdvScaleListAssistant';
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
import PdvScaleForm from '@/Pages/Settings/PdvScales/Partials/PdvScaleForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { formatDateTime } from '@/utils/datetime';
import { Head } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function Index({
    scales,
    filters,
    tqlSchema,
    fieldLabels,
    branches = [],
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['scales', 'filters', 'modalProps', 'branches']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: scales?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.pdv-scales.destroy', id),
        bulkDestroyRoute: route('settings.pdv-scales.bulk-destroy'),
        entityLabel: 'balança',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'model', label: 'Modelo', sortable: true, render: (row) => row.model ?? '—' },
            { key: 'protocol', label: 'Protocolo', sortable: true, render: (row) => row.protocol ?? 'stub' },
            {
                key: 'channels_count',
                label: 'Canais',
                render: (row) => row.channels_count ?? 0,
            },
            {
                key: 'active',
                label: 'Situação',
                sortable: true,
                render: (row) => (row.active ? 'Ativa' : 'Inativa'),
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
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { branches };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Balanças PDV" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-pdv-scales"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Nova balança</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={scales}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'weight-scale',
                        title: 'Nenhuma balança',
                        message: 'Cadastre balanças para usar no terminal PDV.',
                        actionLabel: 'Nova balança',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Nova balança"
                size="lg"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PdvScaleForm {...props} branches={branches} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar balança"
                size="lg"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PdvScaleForm {...props} branches={branches} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListEditModalOverlay>

            <PdvScaleListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
