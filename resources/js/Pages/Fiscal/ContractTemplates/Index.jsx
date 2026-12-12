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
import ContractTemplateForm from '@/Pages/Fiscal/ContractTemplates/Partials/ContractTemplateForm';
import ContractTemplateListAssistant from '@/Components/Ai/ContractTemplateListAssistant';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['items', 'filters', 'modalProps']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.contract-templates.destroy', id),
        bulkDestroyRoute: route('fiscal.contract-templates.bulk-destroy'),
        entityLabel: 'modelo',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'type', label: 'Tipo', sortable: true, render: (row) => (row.type === 'service' ? 'Serviço' : 'Locação') },
            { key: 'active', label: 'Ativo', sortable: true, render: (row) => (row.active ? 'Sim' : 'Não') },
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

    return (
        <>
            <Head title="Modelos de contrato" />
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
                        storageKey="list-columns-contract-templates"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        loading={loading}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo modelo</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable columns={displayColumns} paginator={items} sort={sort} direction={direction} onSort={sortBy} onPageChange={goToPage}
                    onPerPageChange={setPerPage} emptyState={{ icon: 'file-contract', title: 'Nenhum modelo', message: 'Cadastre templates para geração de contratos.', actionLabel: 'Novo modelo', onAction: openCreate }} {...tableSelectionProps} />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Novo modelo de contrato" size="lg" onClose={closeModal}>
                {(_, onClose) => <ContractTemplateForm onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={modalProps} title="Editar modelo de contrato" size="lg" onClose={closeModal}>
                {(props, onClose) => <ContractTemplateForm record={props?.record} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <ContractTemplateListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
