import ModuleListPage from '@/Components/ModuleListPage';
import CommercialDocumentListAssistant from '@/Components/Ai/CommercialDocumentListAssistant';
import { formatDateTime } from '@/utils/datetime';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import { InspectionForm } from '@/Pages/Operation/Inspections/Partials/InspectionForm';
import InspectionShowPanel from '@/Pages/Operation/Inspections/Partials/InspectionShowPanel';
import { inspectionStatusLabels, inspectionStatusTones } from '@/config/constants';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { logisticsScreenItems, logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'returns', 'assets', 'createFormProps', 'modalProps', 'kanban'];

const formatDate = (value) =>
    value ? new Date(value).toLocaleDateString('pt-BR') : '—';

const concludedInspection = new Set(['approved', 'rejected']);

function formatInspectedAt(row) {
    if (!concludedInspection.has(row?.status)) {
        return '—';
    }

    return formatDate(row.inspected_at ?? row.occurred_at);
}

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    returns = [],
    assets = [],
    createFormProps,
    modalProps = null,
    kanban = null,
    exportConfig = null,
    dashboard = null,
}) {
    const lookups = {
        returns: returns.length ? returns : (createFormProps?.returns ?? []),
        assets: assets.length ? assets : (createFormProps?.assets ?? []),
    };

    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);

    const { actionsColumn, bulkActionsBar, tableSelectionProps, cardActionsFor } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: (id) => route('operation.inspections.destroy', id),
        bulkDestroyRoute: route('operation.inspections.bulk-destroy'),
        entityLabel: 'vistoria',
        extraActions: (row) => [
            {
                key: 'show',
                icon: 'eye',
                label: 'Detalhe',
                onClick: () => openModal('show', row.id),
            },
        ],
    });

    const columns = useMemo(
        () => [
            {
                key: 'asset',
                label: 'Bem',
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('show', row.id)}>
                        {row.asset_label || row.asset?.serial_number || row.asset?.asset_tag || row.asset?.product?.name || '—'}
                    </ListRecordLink>
                ),
            },
            {
                key: 'status',
                label: 'Situação',
                sortable: true,
                render: (row) => (
                    <StatusBadge entityType="inspection" value={row.status} labels={inspectionStatusLabels} tones={inspectionStatusTones} />
                ),
            },
            {
                key: 'inspector',
                label: 'Inspetor',
                render: (row) => row.inspector_name || row.inspector?.name || '—',
            },
            {
                key: 'inspected_at',
                label: 'Inspecionado em',
                sortable: true,
                render: (row) => formatInspectedAt(row),
            },
            {
                key: 'returnEntry',
                label: 'Devolução',
                defaultVisible: false,
                render: (row) => {
                    const movement = row.return_entry ?? row.returnEntry ?? row.movement;
                    return movement?.id ? formatDate(movement.occurred_at ?? movement.returned_at) : '—';
                },
            },
            {
                key: 'notes',
                label: 'Observações',
                defaultVisible: false,
                render: (row) => row.notes || '—',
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
        [actionsColumn, openModal],
    );

    const createModalProps = { ...lookups, record: null };
    const editModalProps = modal?.type === 'edit' ? { ...lookups, ...modalProps } : null;
    const showModalProps = modal?.type === 'show' ? modalProps : null;
    const showTitle = showModalProps?.record?.asset_label
        || showModalProps?.record?.asset?.serial_number
        || 'Vistoria';

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Vistorias"
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar nas observações..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-inspections"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="inspection"
                cardActions={cardActionsFor}
                onCardClick={(row) => openModal('show', row.id)}
                onRowClick={(row) => openModal('show', row.id)}
                moreActions={logisticsScreenItems('operation.inspections.index')}
                headerActions={(
                    <>
                        <ListModalOpenButton onClick={openCreate}>Nova vistoria</ListModalOpenButton>
                    </>
                )}
                topContent={logisticsDashboardTop(dashboard, { filters, listOnly })}
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                emptyTitle="Nenhuma vistoria"
                emptyDescription="Registre vistorias de bens no retorno de locação."
                emptyActionLabel="Nova vistoria"
                onEmptyAction={openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title="Nova vistoria"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <InspectionForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar vistoria"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <InspectionForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={showModalProps}
                title={showTitle}
                size="fullscreen"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => <InspectionShowPanel {...props} />}
            </ListModalOverlay>

            <CommercialDocumentListAssistant
                route="operation.inspections.index"
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                recordId={modal?.recordId ?? null}
            />
        </>
    );
}
