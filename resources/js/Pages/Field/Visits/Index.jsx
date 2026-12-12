import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import StatusBadge from '@/Components/StatusBadge';
import {
    ListCreateModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import FieldVisitCharts from '@/Pages/Field/Visits/Partials/FieldVisitCharts';
import FieldVisitInspector from '@/Pages/Field/Visits/Partials/FieldVisitInspector';
import FieldVisitKanbanCard from '@/Pages/Field/Visits/Partials/FieldVisitKanbanCard';
import FieldVisitSummaryCards from '@/Pages/Field/Visits/Partials/FieldVisitSummaryCards';
import VisitShowPanel from '@/Pages/Field/Visits/Partials/VisitShowPanel';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { formatDateTime } from '@/utils/datetime';
import { Head, router, useForm } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';

function VisitForm({ formOptions, onSuccess }) {
    const form = useForm({
        commercial_document_id: '',
        field_activity_type_id: '',
        scheduled_at: '',
        responsible_technician_id: '',
    });

    const submit = (event) => {
        event.preventDefault();
        form.post(route('field.visits.store'), { onSuccess });
    };

    return (
        <form onSubmit={submit} className="space-y-4 p-4">
            <div>
                <label className="text-sm font-medium">Ordem de serviço</label>
                <select className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800" value={form.data.commercial_document_id} onChange={(e) => form.setData('commercial_document_id', e.target.value)} required>
                    <option value="">Selecione</option>
                    {(formOptions.serviceOrders ?? []).map((so) => (
                        <option key={so.id} value={so.id}>{so.number}</option>
                    ))}
                </select>
            </div>
            <div>
                <label className="text-sm font-medium">Tipo de atividade</label>
                <select className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800" value={form.data.field_activity_type_id} onChange={(e) => form.setData('field_activity_type_id', e.target.value)}>
                    <option value="">—</option>
                    {(formOptions.activityTypes ?? []).map((t) => (
                        <option key={t.id} value={t.id}>{t.name}</option>
                    ))}
                </select>
            </div>
            <div>
                <label className="text-sm font-medium">Agendamento</label>
                <input type="datetime-local" className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800" value={form.data.scheduled_at} onChange={(e) => form.setData('scheduled_at', e.target.value)} />
            </div>
            <div>
                <label className="text-sm font-medium">Responsável</label>
                <select className="mt-1 w-full rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800" value={form.data.responsible_technician_id} onChange={(e) => form.setData('responsible_technician_id', e.target.value)}>
                    <option value="">—</option>
                    {(formOptions.technicians ?? []).map((t) => (
                        <option key={t.id} value={t.id}>{t.name}</option>
                    ))}
                </select>
            </div>
            <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white" disabled={form.processing}>Criar visita</button>
        </form>
    );
}

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'kanban', 'modalProps', 'formOptions', 'summary', 'charts'];

export default function Index({
    items,
    kanban,
    filters,
    tqlSchema,
    fieldLabels,
    exportConfig,
    statusEntity,
    formOptions,
    summary = {},
    charts = {},
    modalProps = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const [previewId, setPreviewId] = useState(null);

    useTenantChannel('field.dispatch', '.field.visit.updated', () => {
        router.reload({ only: listOnly, preserveScroll: true });
    });

    const rows = items?.data ?? [];
    const rowIds = rows.map((row) => row.id).join('|');

    useEffect(() => {
        setPreviewId((current) => {
            if (!rows.length) {
                return null;
            }

            return rows.some((row) => row.id === current) ? current : rows[0].id;
        });
    }, [rowIds]);

    const previewRow = useMemo(
        () => rows.find((row) => row.id === previewId) ?? null,
        [rows, previewId],
    );

    const selectPreview = useCallback((row) => {
        if (row?.id) {
            setPreviewId(row.id);
        }
    }, []);

    const handleShow = useCallback((row) => openModal('show', row.id), [openModal]);

    const applyCard = useCallback((key) => {
        reloadListData({
            summary_card: filters.summary_card === key ? null : key,
            page: 1,
        }, listOnly);
    }, [filters.summary_card, listOnly]);

    const columns = useMemo(() => [
        {
            key: 'service_order',
            label: 'O.S.',
            sortable: true,
            render: (row) => row.service_order?.number ?? '—',
        },
        {
            key: 'sequence',
            label: 'Visita',
            sortable: true,
            render: (row) => `#${row.sequence}`,
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => <StatusBadge value={row.status} entityType={statusEntity} />,
        },
        {
            key: 'activity_type',
            label: 'Tipo de atividade',
            defaultVisible: false,
            render: (row) => row.activity_type?.name ?? '—',
        },
        {
            key: 'scheduled_at',
            label: 'Agendamento',
            sortable: true,
            render: (row) => formatDateTime(row.scheduled_at),
        },
        {
            key: 'technician_name',
            label: 'Responsável',
            render: (row) => row.technician_name ?? '—',
        },
        {
            key: 'address_label',
            label: 'Endereço',
            defaultVisible: false,
            render: (row) => row.address_label ?? '—',
        },
        {
            key: 'sla_dispatch_due_at',
            label: 'SLA despacho',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.sla_dispatch_due_at),
        },
        {
            key: 'sla_on_site_due_at',
            label: 'SLA no local',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.sla_on_site_due_at),
        },
        {
            key: 'signed_at',
            label: 'Assinado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.signed_at),
        },
        {
            key: 'impediment_notes',
            label: 'Impedimento',
            defaultVisible: false,
            render: (row) => row.impediment_notes ?? '—',
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
    ], [statusEntity]);

    const topContent = useMemo(() => (
        <>
            <FieldVisitSummaryCards summary={summary} filters={filters} onApply={applyCard} />
            <FieldVisitCharts charts={charts} />
        </>
    ), [summary, filters, charts, applyCard]);

    const asidePanel = useMemo(() => (
        <FieldVisitInspector
            visit={previewRow}
            statusEntity={statusEntity}
            onShow={handleShow}
        />
    ), [previewRow, statusEntity, handleShow]);

    return (
        <>
            <Head title="Visitas de campo" />
            <ModuleListPage
                title="Visitas de campo"
                paginator={items}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="field_visit"
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                exportConfig={exportConfig}
                columns={columns}
                listStorageKey="list-columns-field-visits-v2"
                onRowClick={selectPreview}
                activeRowId={previewId}
                renderCard={(row) => <FieldVisitKanbanCard row={row} />}
                asideLayout="grid"
                aside={asidePanel}
                topContent={topContent}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova visita</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null }} title="Nova visita" onClose={closeModal}>
                {(_props, onClose) => <VisitForm formOptions={formOptions} onSuccess={onClose} />}
            </ListCreateModalOverlay>
            <ListModalOverlay modal={modal} when="show" modalProps={modal?.type === 'show' ? modalProps : null} title="Visita" onClose={closeModal}>
                {(props) => (
                    <VisitShowPanel
                        record={props?.record}
                        statusEntity={statusEntity}
                        transitionStatuses={props?.transitionStatuses ?? []}
                        transitionLabels={props?.transitionLabels ?? {}}
                    />
                )}
            </ListModalOverlay>
            <SpecListAssistant
                route="field.visits.index"
                recordType="field_visit"
                recordId={modal?.type === 'show' ? modal?.recordId : null}
                entityType="field_visit"
                title="Assistente de visitas"
                subtitle="Consultar a agenda de campo"
                suggestions={['Quantas visitas estão atrasadas?', 'Quais visitas estão agendadas para hoje?', 'Mostre as visitas por situação']}
                emptyHint="Pergunte sobre visitas por situação, técnico, data ou O.S., ou peça para filtrar a listagem."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('show', id)}
                columnStorageKey="list-columns-field-visits-v2"
                tableColumns={columns}
            />
        </>
    );
}
