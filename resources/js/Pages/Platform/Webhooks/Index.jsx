import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import DataTable from '@/Components/DataTable';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import WebhookForm from '@/Pages/Platform/Webhooks/Partials/WebhookForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    eventGroups = [],
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(
        filters,
        ['items', 'filters', 'tqlSchema', 'fieldLabels', 'eventGroups', 'modalProps'],
    );

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: (id) => route('platform.webhooks.destroy', id),
        bulkDestroyRoute: route('platform.webhooks.bulk-destroy'),
        entityLabel: 'webhook',
    });

    const columns = useMemo(() => [
        {
            key: 'url',
            label: 'URL de destino',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.url}</ListRecordLink>
            ),
        },
        {
            key: 'events',
            label: 'Eventos',
            sortable: true,
            render: (row) => row.events_summary || row.event_label || row.event || '—',
        },
        {
            key: 'has_secret',
            label: 'Segredo',
            sortable: false,
            render: (row) => (row.has_secret ? '••••••••' : '—'),
        },
        { key: 'active', label: 'Ativo', sortable: true, render: (row) => (row.active ? 'Sim' : 'Não') },
        {
            key: 'last_triggered_at',
            label: 'Último disparo',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.last_triggered_at),
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn, openModal]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const createModalProps = { record: null, eventGroups };
    const editModalProps = modal?.type === 'edit'
        ? { ...modalProps, eventGroups: modalProps?.eventGroups ?? eventGroups }
        : null;
    const hasSearch = Boolean((search || '').trim() || (localTql || '').trim());

    return (
        <>
            <Head title="Webhooks" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-webhooks"
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={<ListModalOpenButton onClick={openCreate}>Novo webhook</ListModalOpenButton>}
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={items}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    onRowClick={(row) => openModal('edit', row.id)}
                    emptyState={{
                        icon: 'plug',
                        title: hasSearch ? 'Nenhum webhook encontrado' : 'Nenhum webhook cadastrado',
                        message: hasSearch
                            ? 'Tente outro termo de busca ou limpe os filtros.'
                            : 'Cadastre um endereço HTTP para receber eventos do sistema.',
                        actionLabel: hasSearch ? undefined : 'Novo webhook',
                        onAction: hasSearch ? undefined : openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title="Novo webhook"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <WebhookForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar webhook"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <WebhookForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="platform.webhooks.index"
                entityType="webhook"
                title="Assistente de webhooks"
                subtitle="Integre eventos do sistema com outras plataformas"
                suggestions={['Envie novos clientes para https://exemplo.com/hook', 'Quais webhooks estão inativos?', 'Pause o webhook do ERP antigo']}
                emptyHint="Diga para onde enviar e quais eventos; eu preparo o webhook para sua confirmação."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-webhooks"
                tableColumns={columns}
            />
        </>
    );
}
