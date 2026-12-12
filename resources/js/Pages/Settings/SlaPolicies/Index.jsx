import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import DataTable from '@/Components/DataTable';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import SlaPolicyForm from '@/Pages/Settings/SlaPolicies/Partials/SlaPolicyForm';
import { ticketPriorityLabels } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

function FlagCell({ value }) {
    return value ? 'Sim' : '—';
}

function formatMinutes(minutes) {
    const value = Number(minutes);
    if (!value || Number.isNaN(value)) {
        return '—';
    }

    if (value % 1440 === 0) {
        return `${value / 1440}d`;
    }

    if (value % 60 === 0) {
        return `${value / 60}h`;
    }

    return `${value} min`;
}

function resolveTarget(targets, priority) {
    const source = targets ?? {};

    if (source[priority] && typeof source[priority] === 'object') {
        return source[priority];
    }

    if (Array.isArray(source)) {
        return source.find((row) => row?.priority === priority) ?? null;
    }

    const values = Object.values(source);

    return values.find((row) => row?.priority === priority) ?? null;
}

function TargetsPreview({ targets = {}, priorities = [] }) {
    const rows = (priorities.length
        ? priorities
        : Object.keys(ticketPriorityLabels).map((value) => ({
            value,
            label: ticketPriorityLabels[value],
        }))
    ).map((priority) => {
        const target = resolveTarget(targets, priority.value);

        return {
            key: priority.value,
            label: priority.label ?? ticketPriorityLabels[priority.value] ?? priority.value,
            first: target?.first_response_minutes,
            resolution: target?.resolution_minutes,
        };
    });

    if (rows.length === 0) {
        return '—';
    }

    return (
        <div className="space-y-0.5 text-xs text-gray-600 dark:text-gray-300">
            {rows.map((row) => (
                <div key={row.key}>
                    {row.label}: {formatMinutes(row.first)} / {formatMinutes(row.resolution)}
                </div>
            ))}
        </div>
    );
}

export default function Index({
    policies,
    filters,
    tqlSchema,
    fieldLabels,
    priorities = [],
    defaultTargets = {},
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, [
        'policies',
        'filters',
        'modalProps',
        'priorities',
        'defaultTargets',
    ]);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: policies?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.sla-policies.destroy', id),
        bulkDestroyRoute: route('settings.sla-policies.bulk-destroy'),
        entityLabel: 'política de SLA',
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true },
            { key: 'is_default', label: 'Padrão', render: (row) => <FlagCell value={row.is_default} /> },
            {
                key: 'use_business_hours',
                label: 'Hora útil',
                sortable: true,
                render: (row) => <FlagCell value={row.use_business_hours} />,
            },
            {
                key: 'pause_on_waiting',
                label: 'Pausa aguardando',
                defaultVisible: false,
                render: (row) => <FlagCell value={row.pause_on_waiting} />,
            },
            {
                key: 'targets',
                label: 'Metas',
                render: (row) => <TargetsPreview targets={row.targets} priorities={priorities} />,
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
        [actionsColumn, priorities],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { priorities, defaultTargets };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <Head title="Políticas de SLA" />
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
                        storageKey="list-columns-sla-policies"
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Nova política</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={policies}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'clock',
                        title: 'Nenhuma política de SLA',
                        message: 'Defina prazos de 1ª resposta e resolução por prioridade.',
                        actionLabel: 'Nova política',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Nova política de SLA"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <SlaPolicyForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar política de SLA"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <SlaPolicyForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="settings.sla-policies.index"
                entityType="sla_policy"
                title="Assistente de SLA"
                subtitle="Criar e ajustar políticas de SLA"
                suggestions={['Crie a política Contrato Ouro com resolução urgente em 4 horas', 'Qual política é a padrão?', 'Compare os prazos de resolução das políticas']}
                emptyHint="Peça para criar uma política de SLA, ajustar prazos por prioridade ou comparar políticas."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => { setLocalTql(tql); fetchList({ search, tql, page: 1 }); }}
                onReloadList={() => fetchList({ search, tql: localTql })}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-sla-policies"
                tableColumns={columns}
            />
        </>
    );
}
