import CustomFieldListAssistant from '@/Components/Ai/CustomFieldListAssistant';
import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import EmptyState from '@/Components/EmptyState';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import CustomFieldForm from '@/Pages/Settings/CustomFields/Partials/CustomFieldForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({
    entityTypes = [],
    fieldTypes = [],
    partnerScopes = [],
    financialTitleScopes = [],
    fields,
    filters,
    defaultSortOrder,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, [
        'fields',
        'filters',
        'modalProps',
        'defaultSortOrder',
        'fieldTypes',
        'entityTypes',
        'partnerScopes',
        'financialTitleScopes',
    ]);

    const [search, setSearch] = useState(filters?.search || '');
    const [localTql, setLocalTql] = useState(filters?.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: fields?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.custom-fields.destroy', id),
        bulkDestroyRoute: route('settings.custom-fields.bulk-destroy'),
        entityLabel: 'campo',
    });

    const entityLabelByValue = useMemo(
        () => Object.fromEntries(entityTypes.map((type) => [type.value, type.label])),
        [entityTypes],
    );
    const scopeLabelByValue = useMemo(
        () => Object.fromEntries(
            [...partnerScopes, ...financialTitleScopes].map((scope) => [scope.value, scope.label]),
        ),
        [partnerScopes, financialTitleScopes],
    );
    const typeLabelByValue = useMemo(
        () => Object.fromEntries(fieldTypes.map((type) => [type.value, type.label])),
        [fieldTypes],
    );

    const columns = useMemo(
        () => [
            {
                key: 'entity_type',
                label: 'Módulo',
                sortable: true,
                render: (row) => entityLabelByValue[row.entity_type] ?? row.entity_type ?? '—',
            },
            {
                key: 'scope',
                label: 'Escopo',
                sortable: true,
                render: (row) => scopeLabelByValue[row.scope] ?? row.scope ?? '—',
            },
            { key: 'key', label: 'Chave', sortable: true },
            { key: 'label', label: 'Rótulo', sortable: true },
            {
                key: 'type',
                label: 'Tipo',
                sortable: true,
                render: (row) => typeLabelByValue[row.type] ?? row.type,
            },
            { key: 'group', label: 'Grupo', render: (row) => row.group || '—' },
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
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, entityLabelByValue, scopeLabelByValue, typeLabelByValue],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { entityTypes, fieldTypes, partnerScopes, financialTitleScopes, defaultSortOrder };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;
    const rowCount = fields?.data?.length ?? 0;
    const hasActiveFilters = Boolean(
        (search || '').trim()
        || (localTql || '').trim()
        || (filters?.search || '').trim()
        || (filters?.tql || '').trim(),
    );
    const showHeroEmpty = rowCount === 0 && !hasActiveFilters && !loading;
    const emptyState = {
        icon: 'sliders',
        title: hasActiveFilters ? 'Nenhum campo extra encontrado' : 'Nenhum campo extra',
        message: hasActiveFilters
            ? 'Nenhum campo extra corresponde à busca ou aos filtros atuais.'
            : 'Crie campos personalizados para parceiros, produtos, bens e títulos. Eles aparecem na aba Campos extras dos cadastros.',
        actionLabel: hasActiveFilters ? undefined : 'Novo campo',
        onAction: hasActiveFilters ? undefined : openCreate,
    };

    return (
        <>
            <Head title="Campos extras" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        searchPlaceholder="Buscar campo extra..."
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-custom-fields"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo campo</ListModalOpenButton>
                        }
                    />
                }
            >
                {showHeroEmpty ? (
                    <EmptyState {...emptyState} />
                ) : (
                    <DataTable
                        loading={loading}
                        columns={displayColumns}
                        paginator={fields}
                        sort={sort}
                        direction={direction}
                        onSort={sortBy}
                        onPageChange={goToPage}
                        onPerPageChange={setPerPage}
                        emptyState={emptyState}
                        {...tableSelectionProps}
                    />
                )}
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Novo campo extra"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <CustomFieldForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar campo extra"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <CustomFieldForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <CustomFieldListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
