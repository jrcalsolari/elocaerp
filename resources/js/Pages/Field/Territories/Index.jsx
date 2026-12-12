import ModuleListPage from '@/Components/ModuleListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import TerritoryForm from '@/Pages/Field/Territories/Partials/TerritoryForm';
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
        entityLabel: 'território',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.territories.archive', row.id), {}, { preserveScroll: true }),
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
            <Head title="Territórios Field" />
            <ModuleListPage
                importConfig={importConfig}
                title="Territórios de campo"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-territories-v2"
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo território</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Novo território" onClose={closeModal}>
                {(_props, onClose) => <TerritoryForm onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <SpecListAssistant
                route="field.territories.index"
                entityType="field_territory"
                title="Assistente de territórios"
                subtitle="Regiões de atendimento da equipe de campo"
                suggestions={['Crie o território Zona Sul', 'Quais territórios estão cadastrados?']}
                emptyHint="Peça para criar ou consultar territórios; o limite no mapa é desenhado na tela."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                columnStorageKey="list-columns-field-territories-v2"
                tableColumns={columns}
            />
        </>
    );
}
