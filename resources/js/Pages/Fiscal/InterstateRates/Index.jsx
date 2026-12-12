import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { useConfirm } from '@/Components/ConfirmDialog';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { ICONS } from '@/config/icons';
import { filterColumns } from '@/Components/ListPageToolbar';
import InterstateRateForm from '@/Pages/Fiscal/InterstateRates/Partials/InterstateRateForm';
import InterstateRateListAssistant from '@/Components/Ai/InterstateRateListAssistant';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head, router } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

function formatRate(value) {
    if (value == null || value === '') {
        return '—';
    }

    const number = Number(value);

    if (Number.isNaN(number)) {
        return '—';
    }

    return `${number.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

export default function Index({
    rates,
    filters,
    tqlSchema,
    fieldLabels,
    brazilianStates = [],
    modalProps = null,
    exportConfig = null,
}) {
    const confirm = useConfirm();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, [
        'rates',
        'filters',
        'modalProps',
        'brazilianStates',
    ]);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [syncing, setSyncing] = useState(false);
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: rates?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.interstate-rates.destroy', id),
        bulkDestroyRoute: route('fiscal.interstate-rates.bulk-destroy'),
        entityLabel: 'alíquota',
    });

    const handleSync = async () => {
        const confirmed = await confirm({
            title: 'Sincronizar catálogo CONFAZ',
            message:
                'Isso irá importar e atualizar os pares UF origem × destino do catálogo CONFAZ. Pares manuais com a mesma origem e destino serão sobrescritos. Deseja continuar?',
            confirmLabel: 'Sincronizar',
        });

        if (!confirmed) {
            return;
        }

        setSyncing(true);
        router.post(route('fiscal.interstate-rates.sync'), {}, {
            preserveScroll: true,
            onFinish: () => setSyncing(false),
        });
    };

    const columns = useMemo(
        () => [
            { key: 'origin_state', label: 'Origem', sortable: true },
            { key: 'dest_state', label: 'Destino', sortable: true },
            {
                key: 'rate_percent',
                label: 'Alíquota (%)',
                sortable: true,
                render: (row) => formatRate(row.rate_percent),
            },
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
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { brazilianStates };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="ICMS interestadual" />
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
                        storageKey="list-columns-interstate-rates"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        moreActions={[
                            { key: 'sync', icon: ICONS.sync, label: syncing ? 'Sincronizando...' : 'Sincronizar catálogo', disabled: syncing, onClick: handleSync },
                        ]}
                        actions={
                            <>
                                <ListModalOpenButton onClick={openCreate}>Nova alíquota</ListModalOpenButton>
                            </>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={rates}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'map',
                        title: 'Nenhuma alíquota cadastrada',
                        message: 'Sincronize o catálogo CONFAZ ou cadastre um par UF origem × destino.',
                        actionLabel: 'Nova alíquota',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Nova alíquota interestadual"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => <InterstateRateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar alíquota interestadual"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => <InterstateRateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <InterstateRateListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
