import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { useConfirm } from '@/Components/ConfirmDialog';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import ListRecordLink from '@/Components/ListRecordLink';
import PrimaryButton from '@/Components/PrimaryButton';
import { partnerPrimaryRelationColumns } from '@/config/partnerListColumns';
import { statusBadge } from '@/config/constants';
import { DEFAULT_WHATSAPP_COUNTRY_CODE } from '@/config/whatsappCountries';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadModalProps, useWorkspaceModal } from '@/hooks/useWorkspaceModal';
import { useListQuery } from '@/hooks/useListQuery';
import PartnerListModals from '@/Pages/Partners/Partials/PartnerListModals';
import PartnerListAssistantButton from '@/Components/Ai/PartnerListAssistantButton';
import { formatDocument, formatPhone } from '@/utils/formErrors';
import { buildCustomFieldColumns, defaultVisibleColumnKeys } from '@/utils/listColumns';
import { resolveNewEntityLabel } from '@/utils/newEntityLabel';
import { buildWhatsAppUrl, hasWhatsAppNumber } from '@/utils/whatsapp';
import { Head, router } from '@inertiajs/react';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

function PartnerWhatsAppLink({ row }) {
    const phone = row.whatsapp || row.phone;
    const countryCode = row.whatsapp_country_code || DEFAULT_WHATSAPP_COUNTRY_CODE;

    if (!phone) {
        return '—';
    }

    const href = hasWhatsAppNumber(countryCode, phone) ? buildWhatsAppUrl(countryCode, phone) : null;

    if (!href) {
        return formatPhone(row.whatsapp || phone);
    }

    return (
        <a
            href={href}
            target="_blank"
            rel="noopener noreferrer"
            title="Abrir conversa no WhatsApp"
            className="text-green-600 hover:underline dark:text-green-400"
        >
            {formatPhone(row.whatsapp || phone)}
        </a>
    );
}

export default function RoleIndex({
    partnerRole,
    partners,
    filters,
    tqlSchema,
    fieldLabels,
    partnerFormProps,
    modalProps = null,
    exportConfig = null,
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    useEffect(() => {
        setSearch(filters.search || '');
        setLocalTql(filters.tql || '');
    }, [filters.search, filters.tql]);
    const confirm = useConfirm();
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['partners', 'filters']);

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

    const handleOpenModal = useCallback((type, recordId = null) => {
        openModal(type, recordId);

        if (type === 'create') {
            return;
        }

        reloadModalProps({ _modal: type, _record: recordId });
    }, [openModal]);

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

    const convertLeadToClient = useCallback(async (row) => {
        if (!partnerRole.convertToClientRoute) {
            return;
        }

        const accepted = await confirm({
            title: 'Tornar cliente?',
            message: 'O mesmo cadastro receberá o papel de cliente. Nenhum registro será duplicado.',
            confirmLabel: 'Tornar cliente',
        });

        if (!accepted) {
            return;
        }

        router.post(route(partnerRole.convertToClientRoute, row.id), {}, {
            preserveScroll: true,
            preserveState: true,
        });
    }, [confirm, partnerRole.convertToClientRoute]);

    const extraActions = useCallback((row) => {
        if (!partnerRole.convertToClientRoute || row.is_client) {
            return [];
        }

        return [{
            key: 'convert-to-client',
            icon: 'user-check',
            label: 'Tornar cliente',
            onClick: () => convertLeadToClient(row),
        }];
    }, [convertLeadToClient, partnerRole.convertToClientRoute]);

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: partners?.data ?? [],
        openModal: (type, id) => handleOpenModal(type, id),
        destroyRoute: (id) => route(partnerRole.destroyRoute, id),
        bulkDestroyRoute: route(`partners.${partnerRole.kind}.bulk-destroy`),
        entityLabel: partnerRole.labelSingular.toLowerCase(),
        extraActions,
    });

    const columns = useMemo(() => [
        {
            key: 'name',
            label: 'Nome',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => handleOpenModal('show', row.id)}>
                    {row.name}
                </ListRecordLink>
            ),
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
            key: 'legal_name',
            label: 'Razão social',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.legal_name || '—',
        },
        {
            key: 'trade_name',
            label: 'Nome fantasia',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.trade_name || '—',
        },
        { key: 'email', label: 'E-mail', sortable: true, render: (row) => row.email || '—' },
        {
            key: 'phone',
            label: 'Telefone',
            render: (row) => (row.phone ? formatPhone(row.phone) : '—'),
        },
        {
            key: 'whatsapp',
            label: 'WhatsApp',
            defaultVisible: false,
            render: (row) => <PartnerWhatsAppLink row={row} />,
        },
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
        ...buildCustomFieldColumns(fieldLabels),
        actionsColumn,
    ], [actionsColumn, fieldLabels, handleOpenModal]);

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const activeModalProps = modal?.type === 'create'
        ? { ...partnerFormProps, partnerRole }
        : modalProps
            ? { ...modalProps, partnerRole }
            : null;

    const newLabel = resolveNewEntityLabel(partnerRole.labelSingular);

    return (
        <>
            <Head title={partnerRole.label} />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey={`list-columns-partners-${partnerRole.kind}`}
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <PrimaryButton type="button" icon="plus" onClick={() => handleOpenModal('create')}>
                                {newLabel}
                            </PrimaryButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={partners}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: partnerRole.icon,
                        title: `Nenhum ${partnerRole.labelSingular.toLowerCase()} encontrado`,
                        message: 'Ajuste os filtros ou cadastre um novo registro.',
                        actionLabel: newLabel,
                        onAction: () => handleOpenModal('create'),
                    }}
                    onRowClick={(row) => handleOpenModal('show', row.id)}
                    {...tableSelectionProps}
                />
            </AppShell>

            <PartnerListModals
                modal={modal}
                modalProps={activeModalProps}
                partnerRole={partnerRole}
                onClose={closeModal}
                onSuccess={handleModalSuccess}
                onOpenModal={handleOpenModal}
            />

            <PartnerListAssistantButton
                recordId={modal?.recordId ?? null}
                partnerRole={partnerRole}
                search={search}
                tql={localTql}
                visibleColumnKeys={visibleColumns}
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
