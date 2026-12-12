import StatusDefinitionListAssistant from '@/Components/Ai/StatusDefinitionListAssistant';
import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import ListSummaryChips from '@/Components/ListSummaryChips';
import StatusBadge from '@/Components/StatusBadge';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import StatusForm, { STATUS_COLOR_LABELS, STATUS_COLOR_TONES } from '@/Pages/Settings/Statuses/Partials/StatusForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { formatDateTime } from '@/utils/datetime';
import { useMemo } from 'react';

const listOnly = ['statuses', 'filters', 'modalProps', 'defaultSortOrder', 'entityTypes', 'moduleCounts'];

function FlagCell({ value }) {
    return value ? 'Sim' : '—';
}

function StatusModuleChips({ entityTypes = [], counts = {}, filters = {} }) {
    const active = filters.entity_type || null;
    const total = Object.values(counts).reduce((sum, count) => sum + Number(count || 0), 0);

    const applyModule = (entityType) => {
        reloadListData(
            {
                ...filters,
                entity_type: entityType,
                page: 1,
            },
            listOnly,
        );
    };

    const items = [
        {
            key: 'all',
            label: 'Todos',
            tone: 'slate',
            value: total,
            active: !active,
            onClick: () => applyModule(null),
        },
        ...entityTypes
            .filter((type) => (counts[type.value] ?? 0) > 0)
            .map((type) => ({
                key: type.value,
                label: type.label,
                tone: 'indigo',
                value: counts[type.value] ?? 0,
                active: active === type.value,
                onClick: () => applyModule(active === type.value ? null : type.value),
            })),
    ];

    return <ListSummaryChips items={items} />;
}

export default function Index({
    entityTypes = [],
    moduleCounts = {},
    statuses,
    filters,
    defaultSortOrder,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const hasSearch = Boolean(filters.search || filters.entity_type || filters.tql);

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: statuses?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.statuses.destroy', id),
        bulkDestroyRoute: route('settings.statuses.bulk-destroy'),
        entityLabel: 'situação',
    });

    const entityLabelByValue = useMemo(
        () => Object.fromEntries(entityTypes.map((type) => [type.value, type.label])),
        [entityTypes],
    );

    const columns = useMemo(
        () => [
            {
                key: 'entity_type',
                label: 'Módulo',
                sortable: true,
                render: (row) => entityLabelByValue[row.entity_type] ?? row.entity_type ?? '—',
            },
            { key: 'key', label: 'Chave', sortable: true },
            {
                key: 'label',
                label: 'Rótulo',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('edit', row.id)}>
                        {row.label}
                    </ListRecordLink>
                ),
            },
            {
                key: 'color',
                label: 'Cor',
                render: (row) => (
                    <StatusBadge value={row.color} labels={STATUS_COLOR_LABELS} tones={STATUS_COLOR_TONES} />
                ),
            },
            { key: 'is_default', label: 'Padrão', render: (row) => <FlagCell value={row.is_default} /> },
            { key: 'affects_stock', label: 'Estoque', defaultVisible: false, render: (row) => <FlagCell value={row.affects_stock} /> },
            { key: 'affects_financial', label: 'Confirmar lanç.', defaultVisible: false, render: (row) => <FlagCell value={row.affects_financial} /> },
            { key: 'blocks_editing', label: 'Bloqueia edição', defaultVisible: false, render: (row) => <FlagCell value={row.blocks_editing} /> },
            { key: 'show_in_listing', label: 'Exibir na listagem', defaultVisible: false, render: (row) => <FlagCell value={row.show_in_listing} /> },
            {
                key: 'is_active',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <span className={`rounded-full px-2 py-0.5 text-xs ${row.is_active ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600'}`}>
                        {row.is_active ? 'Ativo' : 'Inativo'}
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
        [actionsColumn, entityLabelByValue, openModal],
    );

    const formProps = { entityTypes, defaultSortOrder };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;

    return (
        <>
            <ModuleListPage
                title="Situações"
                columns={columns}
                paginator={statuses}
                paginatorKey="statuses"
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar por módulo, chave ou rótulo..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-statuses"
                exportConfig={exportConfig}
                exportFiltersExtra={{ entity_type: filters.entity_type }}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova situação</ListModalOpenButton>}
                emptyTitle={
                    filters.search
                        ? `Nenhum resultado para “${filters.search}”`
                        : hasSearch
                            ? 'Nenhuma situação neste filtro'
                            : 'Nenhuma situação'
                }
                emptyDescription={
                    hasSearch
                        ? 'Tente outro termo, outro módulo ou limpe a busca.'
                        : 'Cadastre situações para os módulos.'
                }
                emptyActionLabel={hasSearch ? null : 'Nova situação'}
                onEmptyAction={hasSearch ? undefined : openCreate}
                topContent={
                    <StatusModuleChips
                        entityTypes={entityTypes}
                        counts={moduleCounts}
                        filters={filters}
                    />
                }
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { ...formProps, record: null }}
                title="Nova situação"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StatusForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar situação"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <StatusForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <StatusDefinitionListAssistant
                columnStorageKey="list-columns-statuses"
                tableColumns={columns}
                search={filters?.search || ''}
                onReloadList={() => reloadListData({}, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
