import ModuleListPage from '@/Components/ModuleListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import FormTemplateForm from '@/Pages/Field/FormTemplates/Partials/FormTemplateForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps'];

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        openModal,
        entityLabel: 'formulário',
        extraActions: (row) => [{
            key: 'archive',
            icon: 'box-archive',
            label: 'Arquivar',
            onClick: () => router.post(route('field.form-templates.archive', row.id), {}, { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>,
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
    ], [actionsColumn, openModal]);

    return (
        <>
            <Head title="Formulários Field" />
            <ModuleListPage
                title="Formulários de visita"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-form-templates-v2"
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Novo formulário" onClose={closeModal}>
                {(_props, onClose) => <FormTemplateForm onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar formulário" onClose={closeModal}>
                {(props, onClose) => <FormTemplateForm record={props?.record} onSuccess={onClose} onCancel={onClose} />}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="field.form-templates.index"
                entityType="field_form_template"
                title="Assistente de formulários"
                subtitle="Monte checklists para os técnicos preencherem em campo"
                suggestions={['Crie um checklist de instalação de ar-condicionado', 'Adicione foto do equipamento ao formulário de vistoria', 'Quais formulários pedem assinatura do cliente?']}
                emptyHint="Descreva o checklist que o técnico deve preencher e eu monto as perguntas."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-field-form-templates-v2"
                tableColumns={columns}
            />
        </>
    );
}
