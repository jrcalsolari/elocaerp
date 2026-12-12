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
import NcmForm from '@/Pages/Fiscal/Ncms/Partials/NcmForm';
import NcmListAssistant from '@/Components/Ai/NcmListAssistant';
import { useRealtime } from '@/contexts/RealtimeContext';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { formatNcmCode } from '@/utils/ncm';
import { pushEphemeralFlash } from '@/utils/pushEphemeralFlash';
import { Head, router } from '@inertiajs/react';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo, useState } from 'react';

export default function Index({ ncms, filters, tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const confirm = useConfirm();
    const { enabled: realtimeEnabled } = useRealtime();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['ncms', 'filters', 'modalProps']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [syncing, setSyncing] = useState(false);
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const handleCatalogSynced = useCallback((payload) => {
        setSyncing(false);

        if (payload?.status === 'failed') {
            pushEphemeralFlash(payload?.message || 'Não foi possível sincronizar os NCMs.', 'error');

            return;
        }

        pushEphemeralFlash(payload?.message || 'Sincronização de NCMs concluída.');
        fetchList({ search, tql: localTql });
    }, [fetchList, localTql, search]);

    useTenantChannel('fiscal.ncms', '.ncm.catalog.synced', handleCatalogSynced);

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: ncms?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.ncms.destroy', id),
        bulkDestroyRoute: route('fiscal.ncms.bulk-destroy'),
        entityLabel: 'NCM',
    });

    const handleSync = async () => {
        const confirmed = await confirm({
            title: 'Sincronizar NCMs',
            message:
                'Isso irá buscar todos os NCMs na BrasilAPI, atualizar os existentes, cadastrar novos e remover (soft delete) os que não existirem mais na tabela oficial. Deseja continuar?',
            confirmLabel: 'Sincronizar',
            variant: 'primary',
        });

        if (!confirmed) {
            return;
        }

        setSyncing(true);
        router.post(route('fiscal.ncms.sync'), {}, {
            preserveScroll: true,
            onError: () => setSyncing(false),
            onSuccess: (page) => {
                const error = page?.props?.flash?.error;

                if ((typeof error === 'string' && error !== '') || !realtimeEnabled) {
                    setSyncing(false);
                }
            },
        });
    };

    const columns = useMemo(
        () => [
            {
                key: 'code',
                label: 'Código',
                sortable: true,
                render: (row) => formatNcmCode(row.code),
            },
            { key: 'description', label: 'Descrição', sortable: true },
            {
                key: 'start_date',
                label: 'Início vigência',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDate(row.start_date),
            },
            {
                key: 'end_date',
                label: 'Fim vigência',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDate(row.end_date),
            },
            {
                key: 'synced_at',
                label: 'Sincronizado em',
                sortable: true,
                defaultVisible: false,
                render: (row) =>
                    row.synced_at ? new Date(row.synced_at).toLocaleString('pt-BR') : '—',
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

    const createModalProps = modal?.type === 'create' ? { record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...modalProps } : null;

    return (
        <>
            <Head title="NCMs" />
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
                        storageKey="list-columns-ncms"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        moreActions={[
                            { key: 'sync', icon: ICONS.sync, label: syncing ? 'Sincronizando...' : 'Sincronizar NCMs', disabled: syncing, onClick: handleSync },
                        ]}
                        actions={
                            <>
                                <ListModalOpenButton onClick={openCreate}>Novo NCM</ListModalOpenButton>
                            </>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={ncms}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'barcode',
                        title: 'Nenhum NCM cadastrado',
                        message: 'Cadastre códigos NCM manualmente ou sincronize com a BrasilAPI.',
                        actionLabel: 'Novo NCM',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { record: null }} title="Novo NCM" size="md" onClose={closeModal}>
                {(props, onClose) => <NcmForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar NCM" size="md" onClose={closeModal}>
                {(props, onClose) => <NcmForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <NcmListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
