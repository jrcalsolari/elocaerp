import CompactFormModal from '@/Components/CompactFormModal';
import DataTable from '@/Components/DataTable';
import ListPageHeader from '@/Components/ListPageHeader';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { filterColumns } from '@/Components/ListPageToolbar';
import { useConfirm } from '@/Components/ConfirmDialog';
import ConnectionForm from '@/Pages/Construtor/Connections/Partials/ConnectionForm';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { useListLoading } from '@/hooks/useListLoading';
import { buildCrudActionsColumn } from '@/utils/listActions';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { formatDateTime } from '@/utils/datetime';
import { NESTED_WORKSPACE_DIALOG_Z_INDEX } from '@/utils/modalZIndex';
import { router } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';

function authTypeLabel(authType) {
    if (authType === 'header') {
        return 'Cabeçalho personalizado';
    }

    return 'Token Bearer';
}

function connectionListParams(filters, overrides = {}) {
    return {
        _modal: 'connections',
        connection_search: overrides.search ?? filters.search ?? '',
        connection_sort: overrides.sort ?? filters.sort ?? null,
        connection_direction: overrides.direction ?? filters.direction ?? null,
        connection_page: overrides.page ?? filters.page ?? 1,
        connection_per_page: overrides.per_page ?? filters.per_page ?? null,
    };
}

export default function ConstrutorConnectionsPanel({ connections, connectionFilters = {}, onClose }) {
    const [search, setSearch] = useState(connectionFilters.search || '');
    const [createOpen, setCreateOpen] = useState(false);
    const { loading } = useListLoading(['connections', 'connectionFilters']);
    const confirm = useConfirm();

    const reloadConnections = useCallback(
        (overrides = {}) => {
            reloadModalProps(connectionListParams(connectionFilters, overrides), [
                'connections',
                'connectionFilters',
                'modalProps',
            ]);
        },
        [connectionFilters],
    );

    const applyFilters = () => reloadConnections({ search, page: 1 });

    const sortBy = useCallback(
        (column) => {
            const nextDirection =
                connectionFilters.sort === column && connectionFilters.direction === 'asc' ? 'desc' : 'asc';

            reloadConnections({ sort: column, direction: nextDirection, page: 1, search });
        },
        [connectionFilters.direction, connectionFilters.sort, reloadConnections, search],
    );

    const goToPage = useCallback(
        (page) => {
            reloadConnections({ page, search });
        },
        [reloadConnections, search],
    );

    const setPerPage = useCallback(
        (perPage) => {
            reloadConnections({ per_page: Number(perPage), page: 1, search });
        },
        [reloadConnections, search],
    );

    const confirmDelete = useCallback(
        async (connection) => {
            const accepted = await confirm({
                title: 'Excluir conexão?',
                message: 'As telas do construtor deixam de usar esta API. As credenciais não poderão ser recuperadas.',
                confirmLabel: 'Excluir',
            });

            if (!accepted) {
                return;
            }

            router.delete(route('construtor.connections.destroy', connection.id), {
                preserveScroll: true,
            });
        },
        [confirm],
    );

    const actionsColumn = useMemo(
        () =>
            buildCrudActionsColumn({
                onDelete: confirmDelete,
            }),
        [confirmDelete],
    );

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'base_url', label: 'URL base', sortable: true },
            {
                key: 'auth_type',
                label: 'Autenticação',
                sortable: true,
                render: (row) => authTypeLabel(row.auth_type),
            },
            {
                key: 'is_active',
                label: 'Ativa',
                sortable: true,
                render: (row) => (row.is_active ? 'Sim' : 'Não'),
            },
            {
                key: 'created_at',
                label: 'Cadastrada em',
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
    const hasSearch = Boolean((search || '').trim() || (connectionFilters.search || '').trim());

    return (
        <>
            <div className="flex h-full min-h-0 flex-col overflow-hidden bg-gray-50 dark:bg-gray-950">
                <div className="flex shrink-0 items-center justify-between gap-4 border-b border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                    <div>
                        <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">Conexões externas</h2>
                        <p className="text-xs text-gray-500 dark:text-gray-400">
                            APIs usadas pelas telas do construtor. As chaves ficam criptografadas no servidor.
                        </p>
                    </div>
                    <div className="flex shrink-0 gap-2">
                        <PrimaryButton type="button" icon="plus" onClick={() => setCreateOpen(true)}>
                            Nova conexão
                        </PrimaryButton>
                        <SecondaryButton type="button" icon="xmark" onClick={onClose}>
                            Fechar
                        </SecondaryButton>
                    </div>
                </div>

                <div className="flex min-h-0 flex-1 flex-col overflow-hidden p-4">
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        searchPlaceholder="Buscar conexões..."
                        columns={columns}
                        storageKey="list-columns-construtor-connections"
                        onColumnsChange={setVisibleColumns}
                    />

                    <div className="mt-4 min-h-0 flex-1 overflow-auto">
                        <DataTable
                            loading={loading}
                            columns={displayColumns}
                            paginator={connections}
                            sort={connectionFilters.sort}
                            direction={connectionFilters.direction}
                            onSort={sortBy}
                            onPageChange={goToPage}
                            onPerPageChange={setPerPage}
                            emptyState={{
                                icon: 'plug',
                                title: hasSearch ? 'Nenhuma conexão encontrada' : 'Nenhuma conexão cadastrada',
                                message: hasSearch
                                    ? 'Nenhuma conexão corresponde à busca atual.'
                                    : 'Cadastre APIs externas para enriquecer telas com dados de fora do ERP.',
                                actionLabel: hasSearch ? undefined : 'Nova conexão',
                                onAction: hasSearch ? undefined : () => setCreateOpen(true),
                            }}
                        />
                    </div>
                </div>
            </div>

            <CompactFormModal
                show={createOpen}
                title="Nova conexão"
                maxWidth="2xl"
                zIndex={NESTED_WORKSPACE_DIALOG_Z_INDEX}
                onClose={() => setCreateOpen(false)}
            >
                <ConnectionForm
                    onCancel={() => setCreateOpen(false)}
                    onSuccess={() => setCreateOpen(false)}
                />
            </CompactFormModal>
        </>
    );
}
