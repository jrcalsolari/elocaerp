import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import { partnerPrimaryRelationColumns } from '@/config/partnerListColumns';
import { partnerRoleLabels, partnerTypeLabels, statusBadge } from '@/config/constants';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadModalProps, useWorkspaceModal } from '@/hooks/useWorkspaceModal';
import { useListQuery } from '@/hooks/useListQuery';
import PartnerListAssistantButton from '@/Components/Ai/PartnerListAssistantButton';
import PartnerListModals from '@/Pages/Partners/Partials/PartnerListModals';
import { formatDocument, formatPhone } from '@/utils/formErrors';
import { formatMoney } from '@/utils/money';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head } from '@inertiajs/react';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

function RoleBadges({ partner }) {
    const roles = Object.entries(partnerRoleLabels).filter(([key]) => partner[key]);

    if (roles.length === 0) {
        return <span className="text-gray-400">—</span>;
    }

    return (
        <div className="flex flex-wrap gap-1">
            {roles.map(([key, label]) => (
                <span
                    key={key}
                    className="rounded-full bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-300"
                >
                    {label}
                </span>
            ))}
        </div>
    );
}

export default function Index({
    partners,
    filters,
    tqlSchema,
    fieldLabels,
    modalProps = null,
    valueSummary = null,
    exportConfig = null,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    useEffect(() => {
        setSearch(filters.search || '');
        setLocalTql(filters.tql || '');
    }, [filters.search, filters.tql]);
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const companyModules = useCompanyModules();
    const showRepresentativeColumn = companyModules.has(['sales', 'rentals']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['partners', 'filters', 'valueSummary']);

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const refreshList = useCallback(() => {
        fetchList({ search, tql: localTql, page: filters.page ?? 1 });
    }, [fetchList, search, localTql, filters.page]);

    const handleModalSuccess = useCallback(() => {
        closeModal();
        refreshList();
    }, [closeModal, refreshList]);

    const handleOpenModal = (type, recordId = null) => {
        openModal(type, recordId);

        if (type === 'create') {
            return;
        }

        reloadModalProps({ _modal: type, _record: recordId });
    };

    const pendingModalFetch = useRef(null);

    useEffect(() => {
        if (!modal?.recordId || modal.type === 'create') {
            pendingModalFetch.current = null;

            return;
        }

        const fetchKey = `${modal.type}:${modal.recordId}`;
        const partnerId = modalProps?.partner?.id ?? modalProps?.partner?.uuid ?? null;

        if (partnerId != null && String(partnerId) === String(modal.recordId)) {
            pendingModalFetch.current = null;

            return;
        }

        if (pendingModalFetch.current === fetchKey) {
            return;
        }

        pendingModalFetch.current = fetchKey;
        reloadModalProps({ _modal: modal.type, _record: modal.recordId });
    }, [modal?.type, modal?.recordId, modalProps?.partner?.id, modalProps?.partner?.uuid]);

    const handleCloseModal = () => {
        closeModal();
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: partners?.data ?? [],
        openModal: (type, id) => handleOpenModal(type, id),
        destroyRoute: (id) => route('partners.destroy', id),
        bulkDestroyRoute: route('partners.bulk-destroy'),
        entityLabel: 'parceiro',
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => (
                <div className="flex items-center gap-2">
                    <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                        {(row.name?.[0] ?? '?').toUpperCase()}
                    </span>
                    <span>{row.name}</span>
                </div>
            ),
        },
        {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            defaultVisible: false,
            render: (row) => partnerTypeLabels[row.type] ?? row.type ?? '—',
        },
        {
            key: 'document',
            label: 'Documento',
            sortable: true,
            render: (row) => (row.document ? formatDocument(row.document, row.type === 'pf' ? 'pf' : 'pj') : '—'),
        },
        {
            key: 'birth_date',
            label: 'Nascimento',
            sortable: true,
            defaultVisible: false,
            render: (row) => (row.type === 'pf' && row.birth_date ? formatDate(row.birth_date) : '—'),
        },
        {
            key: 'trade_name',
            label: 'Nome fantasia',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.trade_name || '—',
        },
        {
            key: 'phone',
            label: 'Telefone',
            sortable: true,
            render: (row) => (row.phone ? formatPhone(row.phone) : '—'),
        },
        {
            key: 'whatsapp',
            label: 'WhatsApp',
            sortable: true,
            defaultVisible: false,
            render: (row) => (row.whatsapp ? formatPhone(row.whatsapp) : '—'),
        },
        {
            key: 'email',
            label: 'E-mail',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.email || '—',
        },
        {
            key: 'legal_name',
            label: 'Razão social',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.legal_name || '—',
        },
        {
            key: 'partner_origin',
            label: 'Origem',
            defaultVisible: false,
            render: (row) => row.partnerOrigin?.name ?? '—',
        },
        {
            key: 'partner_classification',
            label: 'Classificação',
            defaultVisible: false,
            render: (row) => row.partnerClassification?.name ?? '—',
        },
        {
            key: 'credit_limit',
            money: true,
            label: 'Limite de crédito',
            sortable: true,
            defaultVisible: false,
            render: (row) =>
                formatMoney(row.credit_limit),
        },
        ...(showRepresentativeColumn
            ? [{
                key: 'is_representative',
                label: 'Representante',
                defaultVisible: false,
                render: (row) => (row.is_representative ? 'Sim' : 'Não'),
            }]
            : []),
        { key: 'roles', label: 'Papéis', render: (row) => <RoleBadges partner={row} /> },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => {
                const badge = statusBadge(row.status);
                return (
                    <span className={`rounded-full px-2 py-0.5 text-xs ${badge.className}`}>
                        {badge.label}
                    </span>
                );
            },
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) =>
                formatDateTime(row.created_at),
        },
        ...partnerPrimaryRelationColumns(),
        actionsColumn,
    ], [actionsColumn, showRepresentativeColumn]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const activeModalProps = modalProps;

    return (
        <>
            <Head title="Parceiros" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-partners"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        loading={loading}
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)}
                    totalsCount={valueSummary?.count}
                    totalsCountLabel={valueSummary?.count_label}
                    paginator={partners}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'users',
                        title: 'Nenhum parceiro encontrado',
                        message: 'Ajuste os filtros ou cadastre um parceiro em Clientes, Leads ou outro papel.',
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <PartnerListModals
                modal={modal}
                modalProps={activeModalProps}
                onClose={handleCloseModal}
                onSuccess={handleModalSuccess}
                onOpenModal={handleOpenModal}
            />

            <PartnerListAssistantButton
                recordId={modal?.recordId ?? null}

                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => handleOpenModal('show', id)}
            />
        </>
    );
}
