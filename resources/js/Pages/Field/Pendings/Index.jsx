import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import { useConfirm } from '@/Components/ConfirmDialog';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import PendingForm from '@/Pages/Field/Pendings/Partials/PendingForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'statusEntity'];

export default function Index({ items, filters, tqlSchema, fieldLabels, statusEntity, modalProps = null }) {
    const confirm = useConfirm();
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const resolvePending = async (row) => {
        const ok = await confirm({
            title: 'Resolver pendência',
            message: `Marcar “${row.title}” como resolvida?`,
            confirmLabel: 'Resolver',
        });
        if (!ok) return;
        router.post(route('field.pendings.resolve', row.id), {}, { preserveScroll: true });
    };

    const { actionsColumn } = useCrudListPage({
        rows,
        openModal,
        entityLabel: 'pendência',
        extraActions: (row) => (
            row.status !== 'resolved'
                ? [{ key: 'resolve', icon: 'check', label: 'Resolver', onClick: () => resolvePending(row) }]
                : []
        ),
    });

    const columns = useMemo(() => [
        {
            key: 'title',
            label: 'Título',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openModal('show', row.id)}>{row.title}</ListRecordLink>
            ),
        },
        { key: 'status', label: 'Situação', sortable: true, render: (row) => <StatusBadge value={row.status} entityType={statusEntity} /> },
        { key: 'service_order', label: 'O.S.', render: (row) => row.service_order?.number ?? '—' },
        {
            key: 'visit',
            label: 'Visita',
            defaultVisible: false,
            render: (row) => (row.visit?.sequence != null ? `#${row.visit.sequence}` : '—'),
        },
        {
            key: 'asset',
            label: 'Equipamento',
            defaultVisible: false,
            render: (row) => row.asset?.asset_tag ?? row.asset?.serial_number ?? '—',
        },
        {
            key: 'description',
            label: 'Descrição',
            defaultVisible: false,
            render: (row) => row.description ?? '—',
        },
        { key: 'due_at', label: 'Vencimento', sortable: true, render: (row) => formatDateTime(row.due_at) },
        {
            key: 'resolved_at',
            label: 'Resolvida em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.resolved_at),
        },
        {
            key: 'visible_to_customer',
            label: 'Visível ao cliente',
            defaultVisible: false,
            render: (row) => (row.visible_to_customer ? 'Sim' : 'Não'),
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn, openModal, statusEntity]);

    return (
        <>
            <Head title="Pendências" />
            <ModuleListPage
                title="Pendências de campo"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-pendings-v2"
                onRowClick={(row) => openModal('show', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova pendência</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Nova pendência" onClose={closeModal}>
                {(_props, onClose) => <PendingForm onSuccess={onClose} onCancel={onClose} />}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar pendência" onClose={closeModal}>
                {(props, onClose) => <PendingForm record={props?.record} onSuccess={onClose} onCancel={onClose} />}
            </ListEditModalOverlay>
            <ListModalOverlay modal={modal} when="show" modalProps={modal?.type === 'show' ? modalProps : null} title="Pendência" onClose={closeModal}>
                {(props) => (
                    <div className="space-y-3 p-4 text-sm">
                        <p><strong>Título:</strong> {props?.record?.title}</p>
                        <p><strong>Situação:</strong> <StatusBadge value={props?.record?.status} entityType={statusEntity} /></p>
                        <p className="whitespace-pre-wrap">{props?.record?.description}</p>
                    </div>
                )}
            </ListModalOverlay>
            <SpecListAssistant
                route="field.pendings.index"
                entityType="field_pending"
                title="Assistente de pendências"
                subtitle="Consultar pendências de campo"
                suggestions={['Quantas pendências estão abertas?', 'Quais pendências venceram o prazo?', 'Mostre as pendências por situação']}
                emptyHint="Pergunte sobre pendências por situação, prazo, O.S. ou equipamento."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('show', id)}
                columnStorageKey="list-columns-field-pendings-v2"
                tableColumns={columns}
            />
        </>
    );
}
