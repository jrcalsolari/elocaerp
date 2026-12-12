import DataTable from '@/Components/DataTable';
import ListPageHeader from '@/Components/ListPageHeader';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import { filterColumns } from '@/Components/ListPageToolbar';
import { pdvSessionStatusLabels, pdvSessionStatusTones } from '@/config/constants';
import { useListLoading } from '@/hooks/useListLoading';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { defaultVisibleColumnKeys, loadVisibleColumnKeys } from '@/utils/listColumns';
import { formatDateTime } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { useCallback, useMemo, useState } from 'react';

const LIST_STORAGE_KEY = 'list-columns-pdv-sessions-history';
const LIST_ONLY = ['sessionsHistory'];


function buildColumns(onShowSession) {
    return [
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
                <ListRecordLink onClick={() => onShowSession?.(row)}>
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
    ];
}

export default function SessionsHistoryPanel({
    sessions,
    filters = {},
    tqlSchema,
    fieldLabels,
    valueSummary = null,
    onShowSession,
}) {
    const columns = useMemo(() => buildColumns(onShowSession), [onShowSession]);
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [visibleColumns, setVisibleColumns] = useState(() =>
        loadVisibleColumnKeys(LIST_STORAGE_KEY, columns, defaultVisibleColumnKeys(columns)),
    );
    const { loading } = useListLoading(LIST_ONLY);

    const fetchList = useCallback((overrides = {}) => {
        reloadModalProps({
            _modal: 'sessions',
            ...filters,
            search,
            tql: localTql,
            ...overrides,
        }, LIST_ONLY);
    }, [filters, search, localTql]);

    const sortBy = useCallback((column) => {
        const nextDirection = filters.sort === column && filters.direction === 'asc' ? 'desc' : 'asc';
        fetchList({ sort: column, direction: nextDirection, page: 1 });
    }, [filters.sort, filters.direction, fetchList]);

    const displayColumns = useMemo(
        () => filterColumns(columns, visibleColumns),
        [columns, visibleColumns],
    );

    return (
        <div className="space-y-4">
            <ListPageHeader
                search={search}
                onSearchChange={setSearch}
                onApply={() => fetchList({ search, tql: localTql, page: 1 })}
                showSearch
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                tql={localTql}
                onTqlChange={setLocalTql}
                columns={columns}
                storageKey={LIST_STORAGE_KEY}
                onColumnsChange={setVisibleColumns}
                loading={loading}
            />

            <DataTable
                loading={loading || !sessions}
                columns={displayColumns}
                paginator={sessions ?? { data: [], links: [], from: 0, to: 0, total: 0 }}
                sort={filters.sort}
                direction={filters.direction}
                onSort={sortBy}
                onPageChange={(page) => fetchList({ page })}
                onPerPageChange={(perPage) => fetchList({ per_page: Number(perPage), page: 1 })}
                onRowClick={onShowSession}
                columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)}
                totalsCount={valueSummary?.count}
                totalsCountLabel={valueSummary?.count_label}
                emptyState={{
                    icon: 'clock-rotate-left',
                    title: 'Nenhum turno registrado',
                    message: 'Os turnos de caixa aparecem aqui após abertura e fechamento.',
                }}
            />
        </div>
    );
}
