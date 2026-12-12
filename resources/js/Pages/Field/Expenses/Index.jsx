import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ExpenseForm from '@/Pages/Field/Expenses/Partials/ExpenseForm';
import StatusBadge from '@/Components/StatusBadge';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { Head } from '@inertiajs/react';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'statusEntity', 'modalProps', 'formOptions', 'visitPickerOptions'];

export default function Index({ items, filters, tqlSchema, fieldLabels, statusEntity = 'field_expense', formOptions, visitPickerOptions = [], modalProps = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const rows = items?.data ?? [];

    const { actionsColumn } = useCrudListPage({ rows, openModal, entityLabel: 'despesa' });

    const columns = useMemo(() => [
        {
            key: 'technician',
            label: 'Colaborador',
            render: (row) => (
                <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.technician?.partner?.name ?? '—'}</ListRecordLink>
            ),
        },
        { key: 'amount', label: 'Valor', sortable: true, render: (row) => formatMoney(row.amount) },
        {
            key: 'allocations',
            label: 'Rateio (O.S.)',
            render: (row) => {
                const lines = row.allocations ?? [];
                if (lines.length === 0) {
                    return row.visit?.service_order?.number ?? '—';
                }
                return lines.map((a) => `${a.service_order?.number ?? '?'} (${formatMoney(a.amount)})`).join(' · ');
            },
        },
        {
            key: 'visit',
            label: 'Visita',
            defaultVisible: false,
            render: (row) => {
                if (!row.visit) {
                    return '—';
                }
                const os = row.visit.service_order?.number;
                return os ? `O.S. ${os} · #${row.visit.sequence}` : `#${row.visit.sequence}`;
            },
        },
        {
            key: 'description',
            label: 'Descrição',
            defaultVisible: false,
            render: (row) => row.description ?? '—',
        },
        { key: 'status', label: 'Situação', sortable: true, render: (row) => <StatusBadge value={row.status} entityType={statusEntity} /> },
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
    ], [actionsColumn, openModal, statusEntity]);

    return (
        <>
            <Head title="Despesas Field" />
            <ModuleListPage
                title="Despesas de campo"
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                columns={columns}
                listStorageKey="list-columns-field-expenses-v2"
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova</ListModalOpenButton>}
            />
            <ListCreateModalOverlay modal={modal} modalProps={{ record: null, formOptions }} title="Nova despesa" onClose={closeModal}>
                {(_props, onClose) => (
                    <ExpenseForm
                        formOptions={formOptions}
                        visitPickerOptions={visitPickerOptions}
                        onSuccess={onClose}
                        onCancel={onClose}
                    />
                )}
            </ListCreateModalOverlay>
            <ListEditModalOverlay modal={modal} modalProps={modal?.type === 'edit' ? modalProps : null} title="Editar despesa" onClose={closeModal}>
                {(props, onClose) => (
                    <ExpenseForm
                        record={props?.record}
                        formOptions={props?.formOptions ?? formOptions}
                        visitPickerOptions={visitPickerOptions}
                        onSuccess={onClose}
                        onCancel={onClose}
                    />
                )}
            </ListEditModalOverlay>
            <SpecListAssistant
                route="field.expenses.index"
                recordType="field_expense"
                recordId={modal?.type === 'edit' ? modal?.recordId : null}
                entityType="field_expense"
                title="Assistente de despesas de campo"
                subtitle="Totais, situação e rateio das despesas dos técnicos"
                suggestions={['Quanto há em despesas aguardando aprovação?', 'Quais técnicos mais gastaram este mês?', 'Mostre as despesas rejeitadas']}
                emptyHint="Pergunte sobre valores, situação ou técnicos; para lançar uma despesa use o botão Nova."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
                columnStorageKey="list-columns-field-expenses-v2"
                tableColumns={columns}
            />
        </>
    );
}
