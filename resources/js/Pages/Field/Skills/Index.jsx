import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import SkillForm from '@/Pages/Field/Skills/Partials/SkillForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels'];

export default function Index({ items, filters, tqlSchema, fieldLabels, importConfig }) {
    const { modal, openCreate, closeModal } = useIndexWorkspaceModal([]);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        entityLabel: 'habilidade',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.skills.archive', row.id), {}, { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => <ListRecordLink>{row.name}</ListRecordLink>,
        },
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
    ], [actionsColumn]);

    return (
        <>
            <Head title="Habilidades Field" />
            <ModuleListPage
                importConfig={importConfig}
                title="Habilidades de colaboradores"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-skills-v2"
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova habilidade</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Nova habilidade" onClose={closeModal}>
                {(_props, onClose) => <SkillForm onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <SpecListAssistant
                route="field.skills.index"
                entityType="field_skill"
                title="Assistente de habilidades"
                subtitle="Cadastrar e consultar habilidades de técnicos"
                suggestions={['Crie a habilidade NR-35', 'Quais habilidades estão cadastradas?', 'Já existe habilidade de refrigeração?']}
                emptyHint="Peça para cadastrar uma habilidade ou consultar as existentes."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                columnStorageKey="list-columns-field-skills-v2"
                tableColumns={columns}
            />
        </>
    );
}
