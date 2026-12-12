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
import TeamForm from '@/Pages/Field/Teams/Partials/TeamForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'formOptions'];

export default function Index({ items, filters, tqlSchema, fieldLabels, formOptions, modalProps = null, importConfig }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        openModal,
        entityLabel: 'equipe',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.teams.archive', row.id), {}, { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Equipe',
            sortable: true,
            render: (row) => <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>,
        },
        { key: 'technicians_count', label: 'Membros', render: (row) => row.technicians_count },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        {
            key: 'updated_at',
            label: 'Atualizado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.updated_at),
        },
        actionsColumn,
    ], [actionsColumn, openModal]);

    return (
        <>
            <Head title="Equipes Field" />
            <ModuleListPage
                importConfig={importConfig}
                title="Equipes de campo"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-teams-v2"
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null, ...formOptions }} title="Nova equipe" onClose={closeModal}>
                {(_props, onClose) => <TeamForm formOptions={formOptions} onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar equipe" onClose={closeModal}>
                {(props, onClose) => <TeamForm record={props?.record} formOptions={formOptions} onSuccess={onClose} onCancel={onClose} />}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="field.teams.index"
                entityType="field_team"
                title="Assistente de equipes"
                subtitle="Criar e consultar equipes de campo"
                suggestions={['Crie a Equipe Norte', 'Quantos técnicos tem cada equipe?', 'Quais equipes estão sem técnicos?']}
                emptyHint="Peça para criar ou renomear uma equipe, ou consultar quantos técnicos cada uma tem."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-field-teams-v2"
                tableColumns={columns}
            />
        </>
    );
}
