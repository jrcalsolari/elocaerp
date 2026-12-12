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
import ActivityTypeForm from '@/Pages/Field/ActivityTypes/Partials/ActivityTypeForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps'];

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null, importConfig }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        openModal,
        entityLabel: 'tipo de atividade',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.activity-types.archive', row.id), {}, { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>
            ),
        },
        {
            key: 'color',
            label: 'Cor',
            render: (row) => (
                <span className="inline-flex items-center gap-2">
                    <span
                        className="h-4 w-4 shrink-0 rounded-full border border-gray-200 shadow-sm dark:border-gray-600"
                        style={{ backgroundColor: row.color || '#3B82F6' }}
                    />
                    <span className="font-mono text-xs uppercase text-gray-600 dark:text-gray-300">{row.color}</span>
                </span>
            ),
        },
        { key: 'default_duration_minutes', label: 'Duração (min)', sortable: true, render: (row) => row.default_duration_minutes ?? '—' },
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
            <Head title="Tipos de atividade" />
            <ModuleListPage
                importConfig={importConfig}
                title="Tipos de atividade"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-activity-types-v2"
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Novo tipo de atividade" onClose={closeModal}>
                {(_props, onClose) => (
                    <ActivityTypeForm onSuccess={onClose} onCancel={onClose} />
                )}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar tipo de atividade" onClose={closeModal}>
                {(props, onClose) => (
                    <ActivityTypeForm
                        record={props?.record}
                        onSuccess={onClose}
                        onCancel={onClose}
                    />
                )}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="field.activity-types.index"
                entityType="field_activity_type"
                title="Assistente de tipos de atividade"
                subtitle="Criar e ajustar tipos de atividade de campo"
                suggestions={['Crie o tipo Manutenção preventiva com 90 minutos', 'Quais tipos duram mais de 1 hora?', 'Mude a cor da Instalação para verde']}
                emptyHint="Peça para criar um tipo de atividade, ajustar duração/cor ou filtrar a listagem."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-field-activity-types-v2"
                tableColumns={columns}
            />
        </>
    );
}
