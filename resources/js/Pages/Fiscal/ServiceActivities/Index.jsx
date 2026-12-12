import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ServiceActivityListAssistant from '@/Components/Ai/ServiceActivityListAssistant';
import ServiceActivityForm from '@/Pages/Fiscal/ServiceActivities/Partials/ServiceActivityForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { useListQuery } from '@/hooks/useListQuery';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';

const listOnly = ['serviceActivities', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps'];

function formatIssRate(value) {
    if (value == null || value === '') {
        return '—';
    }

    const number = Number(value);

    if (Number.isNaN(number)) {
        return '—';
    }

    return `${number.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}%`;
}

export default function Index({ serviceActivities, filters, tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const { fetchList } = useListQuery(filters, listOnly);
    const searching = Boolean(filters.search);
    const nbsCodes = modalProps?.nbsCodes ?? [];

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: serviceActivities?.data ?? [],
        openModal,
        destroyRoute: (id) => route('fiscal.service-activities.destroy', id),
        bulkDestroyRoute: route('fiscal.service-activities.bulk-destroy'),
        entityLabel: 'atividade',
    });

    const columns = useMemo(
        () => [
            { key: 'service_code', label: 'Código', sortable: true, render: (row) => row.service_code || '—' },
            {
                key: 'description',
                label: 'Descrição',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.description}</ListRecordLink>
                ),
            },
            { key: 'iss_rate', label: 'ISS %', render: (row) => formatIssRate(row.iss_rate) },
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
        [actionsColumn, openModal],
    );

    const createModalProps = { record: null, nbsCodes };
    const editModalProps = modal?.type === 'edit' ? modalProps : null;

    return (
        <>
            <ModuleListPage
                title="Atividades de serviço"
                columns={columns}
                paginator={serviceActivities}
                paginatorKey="serviceActivities"
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-service-activities"
                exportConfig={exportConfig}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova atividade</ListModalOpenButton>}
                emptyTitle={searching ? `Nenhum resultado para “${filters.search}”` : 'Nenhuma atividade cadastrada'}
                emptyDescription={searching
                    ? 'Tente outro termo ou limpe a busca.'
                    : 'Cadastre códigos de serviço para emissão fiscal.'}
                emptyActionLabel={searching ? null : 'Nova atividade'}
                onEmptyAction={searching ? undefined : openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title="Nova atividade de serviço"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <ServiceActivityForm nbsCodes={props?.nbsCodes ?? nbsCodes} onCancel={onClose} onSuccess={onClose} />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar atividade de serviço"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <ServiceActivityForm
                        record={props?.record}
                        nbsCodes={props?.nbsCodes ?? []}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListEditModalOverlay>

            <ServiceActivityListAssistant
                columnStorageKey="list-columns-service-activities"
                tableColumns={columns}
                search={filters.search || ''}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search: filters.search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search: filters.search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
