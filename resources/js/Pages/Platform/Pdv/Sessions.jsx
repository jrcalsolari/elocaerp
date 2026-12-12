import ModuleListPage from '@/Components/ModuleListPage';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import {
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import SessionShowPanel from '@/Pages/Platform/Pdv/Partials/SessionShowPanel';
import { pdvSessionStatusLabels, pdvSessionStatusTones } from '@/config/constants';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useCallback, useMemo } from 'react';
import { formatMoney } from '@/utils/money';

export default function Sessions({
    sessions,
    filters,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    valueSummary = null,
}) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);

    const showSessionProps = modal?.type === 'show-session' ? modalProps : null;

    const handleShowSession = useCallback((row) => {
        openModal('show-session', row.id);
    }, [openModal]);

    const columns = useMemo(() => [
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => (
                <StatusBadge value={row.status} labels={pdvSessionStatusLabels} tones={pdvSessionStatusTones} />
            ),
        },
        {
            key: 'register',
            label: 'Caixa',
            render: (row) => row.register?.name ?? '—',
        },
        {
            key: 'branch',
            label: 'Filial',
            render: (row) => row.branch?.name ?? '—',
        },
        {
            key: 'opening_balance',
            money: true,
            label: 'Saldo abertura',
            sortable: true,
            render: (row) => formatMoney(row.opening_balance),
        },
        {
            key: 'closing_balance',
            money: true,
            label: 'Saldo fechamento',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.closing_balance),
        },
        {
            key: 'opened_at',
            label: 'Abertura',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => handleShowSession(row)}>
                    {formatDateTime(row.opened_at)}
                </ListRecordLink>
            ),
        },
        {
            key: 'closed_at',
            label: 'Fechamento',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.closed_at),
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
    ], [handleShowSession]);

    return (
        <>
        <ModuleListPage
            title="Histórico de turnos PDV"
            columns={columns}
            paginator={sessions}
            paginatorKey="sessions"
            filters={filters}
            listOnly={['sessions', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'valueSummary']}
            valueSummary={valueSummary}
            search
            tqlSchema={tqlSchema}
            fieldLabels={fieldLabels}
            listStorageKey="list-columns-pdv-sessions-history"
            onRowClick={handleShowSession}
            headerActions={
                <button
                    type="button"
                    onClick={() => router.visit(route('platform.pdv.index'))}
                    className="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200"
                >
                    Voltar ao PDV
                </button>
            }
            emptyTitle="Nenhum turno registrado"
            emptyDescription="Os turnos de caixa aparecem aqui após abertura e fechamento."
        />

            <ListModalOverlay
                modal={modal?.type === 'show-session' ? modal : null}
                modalProps={showSessionProps}
                when="show-session"
                title="Visualizar turno"
                recordKey="session"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props) => <SessionShowPanel {...props} />}
            </ListModalOverlay>
        </>
    );
}
