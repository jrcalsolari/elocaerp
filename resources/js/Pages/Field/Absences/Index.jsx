import ModuleListPage from '@/Components/ModuleListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import AbsenceForm from '@/Pages/Field/Absences/Partials/AbsenceForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'technicians'];

export default function Index({ items, filters, tqlSchema, fieldLabels, technicians = [] }) {
    const { modal, openCreate, closeModal } = useIndexWorkspaceModal([]);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({
        rows,
        entityLabel: 'ausência',
        extraActions: (row) => [{
            key: 'remove',
            icon: 'trash',
            label: 'Remover',
            onClick: () => router.delete(route('field.absences.destroy', row.id), { preserveScroll: true }),
        }],
    });

    const columns = useMemo(() => [
        { key: 'tech', label: 'Colaborador', render: (row) => row.technician?.partner?.name ?? '—' },
        { key: 'starts', label: 'Início', sortable: true, render: (row) => formatDateTime(row.starts_at) },
        { key: 'ends', label: 'Fim', sortable: true, render: (row) => formatDateTime(row.ends_at) },
        { key: 'reason', label: 'Motivo', render: (row) => row.reason ?? '—' },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn]);

    return (
        <>
            <Head title="Ausências Field" />
            <ModuleListPage
                title="Ausências de colaboradores"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-absences-v2"
                headerActions={<ListModalOpenButton onClick={openCreate}>Registrar ausência</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Nova ausência" onClose={closeModal}>
                {(_props, onClose) => <AbsenceForm technicians={technicians} onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <SpecListAssistant
                route="field.absences.index"
                entityType="field_absence"
                title="Assistente de ausências"
                subtitle="Férias, atestados e folgas que bloqueiam a agenda"
                suggestions={['Registre férias do técnico João de 10 a 24/01', 'Quem está ausente esta semana?', 'Ausências por atestado neste mês']}
                emptyHint="Peça para registrar uma ausência ou consultar quem está fora da agenda."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                columnStorageKey="list-columns-field-absences-v2"
                tableColumns={columns}
            />
        </>
    );
}
