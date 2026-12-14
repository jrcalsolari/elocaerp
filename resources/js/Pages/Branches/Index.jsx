import BranchListAssistant from '@/Components/Ai/BranchListAssistant';
import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import BranchForm from '@/Pages/Branches/Partials/BranchForm';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { formatDateTime } from '@/utils/datetime';
import { formatDocument, formatPhone } from '@/utils/formErrors';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { useMemo } from 'react';

const listOnly = ['branches', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps'];

function formatBranchDocument(value) {
    const digits = String(value ?? '').replace(/\D/g, '');

    if (digits.length === 11) {
        return formatDocument(digits, 'pf');
    }

    if (digits.length === 14) {
        return formatDocument(digits, 'pj');
    }

    return value || '—';
}

export default function Index({ branches, filters, tqlSchema, fieldLabels, modalProps = null, exportConfig = null }) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const searching = Boolean(filters.search);

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: branches?.data ?? [],
        openModal,
        destroyRoute: (id) => route('branches.destroy', id),
        bulkDestroyRoute: route('branches.bulk-destroy'),
        entityLabel: 'filial',
    });

    const columns = useMemo(
        () => [
            {
                key: 'name',
                label: 'Nome',
                sortable: true,
                render: (row) => (
                    <ListRecordLink onClick={() => openModal('edit', row.id)}>{row.name}</ListRecordLink>
                ),
            },
            { key: 'trade_name', label: 'Nome fantasia', sortable: true, render: (row) => row.trade_name || '—' },
            { key: 'document', label: 'CNPJ', sortable: true, render: (row) => formatBranchDocument(row.document) },
            { key: 'email', label: 'E-mail', defaultVisible: false, render: (row) => row.email || '—' },
            { key: 'phone', label: 'Telefone', defaultVisible: false, render: (row) => (row.phone ? formatPhone(row.phone) : '—') },
            { key: 'is_main', label: 'Matriz', render: (row) => (row.is_main ? 'Sim' : '—') },
            { key: 'active', label: 'Ativa', sortable: true, render: (row) => (row.active ? 'Sim' : 'Não') },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, openModal],
    );

    const createModalProps = { record: null };
    const editModalProps = modal?.type === 'edit' ? modalProps : null;

    return (
        <>
            <ModuleListPage
                title="Filiais"
                columns={columns}
                paginator={branches}
                paginatorKey="branches"
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-branches"
                exportConfig={exportConfig}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                onRowClick={(row) => openModal('edit', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Nova filial</ListModalOpenButton>}
                emptyTitle={searching ? `Nenhum resultado para “${filters.search}”` : 'Nenhuma filial'}
                emptyDescription={searching
                    ? 'Tente outro termo ou limpe a busca.'
                    : 'Cadastre filiais do tenant.'}
                emptyActionLabel={searching ? null : 'Nova filial'}
                onEmptyAction={searching ? undefined : openCreate}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps}
                title="Nova filial"
                size="fullscreen"
                onClose={closeModal}
            >
                {(_, onClose) => <BranchForm onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar filial"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <BranchForm
                        record={props?.record}
                        attendance={props?.attendance}
                        certificateInfo={props?.certificateInfo}
                        cscInfo={props?.cscInfo}
                        nfceEmissionInfo={props?.nfceEmissionInfo}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListEditModalOverlay>

            <BranchListAssistant
                columnStorageKey="list-columns-branches"
                tableColumns={columns}
                search={filters.search ?? ''}
                tql={filters.tql ?? ''}
                onApplyFilter={(tql) => reloadListData(
                    { tql, search: filters.search ?? '', page: 1 },
                    listOnly,
                )}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('edit', id)}
            />
        </>
    );
}
