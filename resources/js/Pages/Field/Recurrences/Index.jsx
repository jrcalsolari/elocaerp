import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import RecurrenceForm from '@/Pages/Field/Recurrences/Partials/RecurrenceForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDate } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'formOptions'];

export default function Index({ items, filters, tqlSchema, fieldLabels, formOptions, modalProps = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        openModal,
        entityLabel: 'recorrência',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.recurrences.archive', row.id), {}, { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>,
        },
        { key: 'partner', label: 'Cliente', render: (row) => row.partner?.name ?? '—' },
        {
            key: 'activity_type',
            label: 'Tipo de atividade',
            defaultVisible: false,
            render: (row) => row.activity_type?.name ?? '—',
        },
        { key: 'next_run_on', label: 'Próxima', sortable: true, render: (row) => formatDate(row.next_run_on) },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDate(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn, openModal]);

    return (
        <>
            <Head title="Recorrências Field" />
            <ModuleListPage
                title="Planos / recorrências"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-recurrences-v2"
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null, ...formOptions }} title="Nova recorrência" onClose={closeModal}>
                {(_props, onClose) => <RecurrenceForm formOptions={formOptions} onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar recorrência" onClose={closeModal}>
                {(props, onClose) => <RecurrenceForm record={props?.record} formOptions={formOptions} onSuccess={onClose} onCancel={onClose} />}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="field.recurrences.index"
                entityType="field_recurrence"
                title="Assistente de recorrências"
                subtitle="Criar e consultar planos de visitas periódicas"
                suggestions={['Crie a recorrência Preventiva mensal para o cliente Acme', 'Quais recorrências geram visitas esta semana?', 'Mude a próxima geração da Preventiva mensal para dia 10']}
                emptyHint="Peça para criar ou ajustar uma recorrência, ou consulte as próximas gerações."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-field-recurrences-v2"
                tableColumns={columns}
            />
        </>
    );
}
