import ModuleListPage from '@/Components/ModuleListPage';
import BulkActionsBarExtended from '@/Components/BulkActionsBarExtended';
import Icon from '@/Components/Icon';
import ListRecordLink from '@/Components/ListRecordLink';
import StatusBadge from '@/Components/StatusBadge';
import TableRowActions from '@/Components/TableRowActions';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import { useConfirm } from '@/Components/ConfirmDialog';
import { ListCreateModalOverlay, ListModalOpenButton, ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import { useCancelListPage } from '@/hooks/useCancelListPage';
import { usePermission } from '@/hooks/usePermission';
import { FinancialTitleCreateForm } from '@/Pages/Financial/Titles/Partials/FinancialTitleCreateForm';
import { FinancialTitleEditForm } from '@/Pages/Financial/Titles/Partials/FinancialTitleEditForm';
import { useFinancialTitleMoreActionItems } from '@/Pages/Financial/Titles/Partials/FinancialTitleMoreActions';
import FinancialTransferModal from '@/Pages/Financial/Titles/Partials/FinancialTransferModal';
import FinancialTitleSummaryCards from '@/Pages/Financial/Titles/Partials/FinancialTitleSummaryCards';
import ReceivableTitleInspector from '@/Pages/Financial/Titles/Partials/ReceivableTitleInspector';
import FinancialTitleDueCalendar from '@/Pages/Financial/Titles/Partials/FinancialTitleDueCalendar';
import FinancialTitleShowPanel, { displayStatus, formatDate } from '@/Pages/Financial/Titles/Partials/FinancialTitleShowPanel';
import SettlementForm from '@/Pages/Financial/Settlements/Partials/SettlementForm';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import CommercialDocumentOriginModal from '@/Components/CommercialDocumentOriginModal';
import FinancialTitleRelatedLinks from '@/Pages/Financial/Titles/Partials/FinancialTitleRelatedLinks';
import { financialTitleStatusLabels, financialTitleStatusTones, fiscalDocumentTypeLabels } from '@/config/constants';
import { useCommercialDocumentOrigin } from '@/hooks/useCommercialDocumentOrigin';
import TitleBalanceBar from '@/Components/TitleBalanceBar';
import { relation } from '@/utils/model';
import { FINANCIAL_TITLE_ORIGIN_HINT, canCancelFinancialTitle, canReverseSettlement, isManualFinancialTitle } from '@/utils/financialTitleOrigin';
import { financialTitleDescriptor, financialTitleKindLabel, financialTitleTypeLabel } from '@/utils/financialTitleDisplay';
import DefaultKanbanCardBody from '@/Components/Kanban/DefaultKanbanCardBody';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useState } from 'react';
import SecondaryButton from '@/Components/SecondaryButton';
import FinancialTitleListAssistant from '@/Components/Ai/FinancialTitleListAssistant';

const listOnly = [
    'items',
    'filters',
    'direction',
    'summary',
    'valueSummary',
    'tqlSchema',
    'fieldLabels',
    'createFormProps',
    'modalProps',
    'settlementFormProps',
    'statusCatalog',
    'kanban',
    'calendar',
    'calendarMonth',
    'partnerAging',
];

function resolveStatusCatalog(catalog) {
    return {
        labels: catalog?.labels ?? financialTitleStatusLabels,
        tones: catalog?.tones ?? financialTitleStatusTones,
        settledKeys: catalog?.settledKeys ?? ['paid'],
        cancelledKeys: catalog?.cancelledKeys ?? ['cancelled'],
        openForSettlementKeys: catalog?.openForSettlementKeys ?? ['open', 'partial'],
    };
}

function settleActionLabel(row, direction) {
    const type = direction || row.type;

    return type === 'payable' ? 'Confirmar pagamento' : 'Confirmar recebimento';
}

function canSettleTitle(row, statusCatalog) {
    const { openForSettlementKeys } = resolveStatusCatalog(statusCatalog);

    return openForSettlementKeys.includes(row.status)
        && Number(row.paid_amount ?? 0) < Number(row.amount);
}

function buildFinancialTitleMenuItems({
    row,
    direction,
    statusCatalog,
    handleSettle,
    handleReverseTitle,
    handleDuplicate,
    handlePrintReceipt,
    handlePrintInvoice,
    handlePrintFiscal,
    includeSettle = true,
    confirmCancel,
    canCancelRow,
    canReverseRow = false,
}) {
    const { settledKeys, openForSettlementKeys } = resolveStatusCatalog(statusCatalog);
    const menuItems = [];

    if (
        includeSettle
        && openForSettlementKeys.includes(row.status)
        && Number(row.paid_amount ?? 0) < Number(row.amount)
    ) {
        menuItems.push({
            key: 'settle',
            icon: 'check',
            label: settleActionLabel(row, direction),
            onClick: () => handleSettle(row),
        });
    }

    if (
        canReverseRow
        && (Number(row.paid_amount ?? 0) > 0 || settledKeys.includes(row.status))
        && canReverseSettlement(row)
    ) {
        menuItems.push({
            key: 'reverse',
            icon: 'rotate-left',
            label: 'Cancelar confirmação',
            onClick: () => handleReverseTitle(row),
        });
    }

    menuItems.push({
        key: 'duplicate',
        icon: 'plus',
        label: 'Duplicar título',
        onClick: () => handleDuplicate(row),
    });

    if (relation(row, 'commercialDocument')) {
        menuItems.push({
            key: 'invoice',
            icon: 'file-lines',
            label: 'Imprimir fatura',
            onClick: () => handlePrintInvoice(row),
        });
    }

    if (Number(row.paid_amount ?? 0) > 0) {
        menuItems.push({
            key: 'receipt',
            icon: 'receipt',
            label: 'Imprimir recibo',
            onClick: () => handlePrintReceipt(row),
        });
    }

    for (const doc of row.authorized_fiscal_documents ?? []) {
        const typeLabel = fiscalDocumentTypeLabels[doc.type] ?? 'Nota fiscal';
        menuItems.push({
            key: `print-fiscal-${doc.id}`,
            icon: 'file-invoice',
            label: `Imprimir ${typeLabel}`,
            onClick: () => handlePrintFiscal(doc),
        });
    }

    if (canCancelRow?.(row)) {
        menuItems.push({
            key: 'cancel',
            icon: 'ban',
            label: 'Cancelar título',
            onClick: () => confirmCancel(row.id, row),
        });
    }

    return menuItems;
}

function buildFinancialTitleCardActions({
    row,
    direction,
    statusCatalog,
    handleShow,
    handleEdit,
    handleSettle,
    handleReverseTitle,
    handleDuplicate,
    handlePrintReceipt,
    handlePrintInvoice,
    handlePrintFiscal,
    confirmCancel,
    canCancelRow,
    canReverseRow = false,
}) {
    const { settledKeys, cancelledKeys } = resolveStatusCatalog(statusCatalog);
    const actions = [
        {
            key: 'show',
            icon: 'eye',
            label: 'Visualizar',
            onClick: () => handleShow(row),
        },
    ];

    if (canSettleTitle(row, statusCatalog)) {
        actions.push({
            key: 'settle',
            icon: 'check',
            label: settleActionLabel(row, direction),
            onClick: () => handleSettle(row),
        });
    }

    if (!settledKeys.includes(row.status) && !cancelledKeys.includes(row.status)) {
        actions.push({
            key: 'edit',
            icon: 'pen',
            label: 'Editar',
            onClick: () => handleEdit(row),
        });
    }

    return [
        ...actions.map((action) => ({ placement: 'inline', ...action })),
        ...buildFinancialTitleMenuItems({
            row,
            direction,
            statusCatalog,
            handleSettle,
            handleReverseTitle,
            handleDuplicate,
            handlePrintReceipt,
            handlePrintInvoice,
            handlePrintFiscal,
            includeSettle: false,
            confirmCancel,
            canCancelRow,
            canReverseRow,
        }).map((action) => ({
            ...action,
            placement: 'menu',
            tone: action.key === 'cancel' ? 'danger' : action.tone,
        })),
    ];
}

function buildColumns({
    direction,
    statusCatalog,
    handleShow,
    handleEdit,
    handleSettle,
    handleReverseTitle,
    handleDuplicate,
    handlePrintReceipt,
    handlePrintInvoice,
    handlePrintFiscal,
    handleOpenCommercialDocument,
    openPartnerSearch,
    confirmCancel,
    canCancelRow,
    canReverseRow = false,
    onSelectRow = null,
}) {
    const { labels, tones, settledKeys, cancelledKeys } =
        resolveStatusCatalog(statusCatalog);

    const cols = [
        {
            key: 'description',
            label: 'Descrição',
            sortable: true,
            render: (row) => {
                const typeLabel = financialTitleTypeLabel(row.type);

                return (
                    <div className="flex items-center gap-2">
                        {typeLabel && (
                            <span className="inline-flex shrink-0 rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                {typeLabel}
                            </span>
                        )}
                        <ListRecordLink onClick={() => (onSelectRow ? onSelectRow(row) : handleShow(row))}>
                            {financialTitleDescriptor(row)}
                        </ListRecordLink>
                    </div>
                );
            },
        },
        {
            key: 'partner',
            label: 'Entidade',
            render: (row) =>
                row.partner?.name ? (
                    <button
                        type="button"
                        onClick={() => openPartnerSearch?.(row.partner.name)}
                        className="text-left text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                    >
                        {row.partner.name}
                    </button>
                ) : (
                    '—'
                ),
        },
        {
            key: 'commercial_document',
            label: 'Documento origem',
            render: (row) => (
                <FinancialTitleRelatedLinks
                    commercialDocument={relation(row, 'commercialDocument')}
                    relatedDocuments={row.related_commercial_documents ?? []}
                    onOpenCommercialDocument={handleOpenCommercialDocument}
                />
            ),
        },
        {
            key: 'chart_of_account',
            label: 'Plano',
            render: (row) => {
                const chart = relation(row, 'chartOfAccount');

                return chart ? `${chart.code} — ${chart.name}` : '—';
            },
        },
        {
            key: 'payment_method',
            label: 'Pagamento',
            render: (row) => relation(row, 'paymentMethod')?.name ?? '—',
        },
        {
            key: 'due_date',
            label: direction === 'receivable' || direction === 'payable' ? 'Data' : 'Vencimento',
            sortable: true,
            render: (row) => formatDate(row.due_date),
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => (
                <StatusBadge
                    entityType="financial_title"
                    value={displayStatus(row)}
                    labels={labels}
                    tones={tones}
                />
            ),
        },
        {
            key: 'amount',
            money: true,
            label: 'Valor / saldo',
            sortable: true,
            cellClassName: 'whitespace-nowrap',
            render: (row) => (
                <TitleBalanceBar amount={row.amount} paidAmount={row.paid_amount} />
            ),
        },
    ];

    if (!direction) {
        cols.splice(3, 0, {
            key: 'type',
            label: 'Tipo',
            sortable: true,
            render: (row) => (row.type === 'receivable' ? 'A receber' : 'A pagar'),
        });
    }

    cols.push({
        key: 'actions',
        label: '',
        alwaysVisible: true,
        render: (row) => {
            const extraActions = [
                {
                    key: 'show',
                    icon: 'eye',
                    label: 'Visualizar',
                    onClick: () => handleShow(row),
                },
            ];

            if (canSettleTitle(row, statusCatalog)) {
                extraActions.push({
                    key: 'settle',
                    icon: 'check',
                    label: settleActionLabel(row, direction),
                    onClick: () => handleSettle(row),
                });
            }

            return (
                <div className="flex items-center gap-1">
                    <TableRowActions
                        extraActions={extraActions}
                        onEdit={
                            !settledKeys.includes(row.status) && !cancelledKeys.includes(row.status)
                                ? () => handleEdit(row)
                                : undefined
                        }
                    />
                    <TableRowActionsMenu
                        items={buildFinancialTitleMenuItems({
                            row,
                            direction,
                            statusCatalog,
                            handleSettle,
                            handleReverseTitle,
                            handleDuplicate,
                            handlePrintReceipt,
                            handlePrintInvoice,
                            handlePrintFiscal,
                            includeSettle: false,
                            confirmCancel,
                            canCancelRow,
                            canReverseRow,
                        })}
                    />
                </div>
            );
        },
    });

    return cols;
}

export default function Index({
    items,
    filters,
    direction,
    summary = {},
    valueSummary = null,
    tqlSchema,
    fieldLabels,
    createFormProps,
    modalProps = null,
    settlementFormProps = {},
    transferFormProps = {},
    statusCatalog = null,
    kanban = null,
    calendar = null,
    calendarMonth = null,
    partnerAging = {},
    importConfig = null,
}) {
    const status = resolveStatusCatalog(statusCatalog);
    const { can } = usePermission();
    const canReverseSettlements = can('financial.settlements.delete');
    const { url } = usePage();
    const confirm = useConfirm();
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { openTab } = useWorkspaceTabs();
    const [calendarView, setCalendarView] = useState(() => filters?.view === 'calendar');
    const [previewId, setPreviewId] = useState(null);
    const [calendarProcessing, setCalendarProcessing] = useState(false);
    const {
        originModal,
        openCommercialDocument,
        closeCommercialDocument,
    } = useCommercialDocumentOrigin();
    const [settleRow, setSettleRow] = useState(null);
    const { open: openPrintPreview } = usePrintPreview();
    const openCreate = () => openModal('create');

    const openPartnerSearch = useCallback((name) => {
        if (!name) {
            return;
        }

        openTab({ route: 'partners.index' });
        router.visit(workspacePathname(route('partners.index')), {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => reloadListData({ search: name }),
        });
    }, [openTab]);

    const rowIds = (items?.data ?? []).map((row) => row.id).join('|');

    useEffect(() => {
        if ((direction !== 'receivable' && direction !== 'payable') || calendarView) {
            return;
        }

        const list = items?.data ?? [];

        setPreviewId((current) => {
            if (!list.length) {
                return null;
            }

            return list.some((row) => row.id === current) ? current : list[0].id;
        });
    }, [calendarView, direction, rowIds]);

    const previewRow = useMemo(
        () => (items?.data ?? []).find((row) => row.id === previewId) ?? null,
        [items?.data, previewId],
    );

    const selectPreview = useCallback((row) => {
        if (row?.id) {
            setPreviewId(row.id);
        }
    }, []);

    const handleShow = useCallback((row) => openModal('show-title', row.id), [openModal]);
    const handleEdit = useCallback((row) => openModal('edit-title', row.id), [openModal]);
    const handleSettle = useCallback((row) => {
        setSettleRow(row);
        openModal('settle-title', row.id, { skipReload: true });
    }, [openModal]);
    const handleDuplicate = useCallback((row) => openModal('duplicate', row.id), [openModal]);
    const handlePrintReceipt = useCallback((row) => {
        openPrintPreview(
            absoluteRoute('financial.titles.receipt.print', row.id),
            `Recibo — ${row.description ?? 'Pagamento'}`,
        );
    }, [openPrintPreview]);
    const handlePrintInvoice = useCallback((row) => {
        openPrintPreview(
            absoluteRoute('financial.titles.invoice', row.id),
            `Fatura — ${row.description ?? row.id}`,
        );
    }, [openPrintPreview]);
    const handlePrintFiscal = useCallback((doc) => {
        const typeLabel = fiscalDocumentTypeLabels[doc.type] ?? 'Nota fiscal';
        openPrintPreview(
            absoluteRoute('fiscal.documents.print', doc.id),
            `Imprimir ${typeLabel}`,
        );
    }, [openPrintPreview]);
    const handleCloseModal = useCallback(() => {
        setSettleRow(null);
        closeModal();
    }, [closeModal]);

    const handleReverseTitle = useCallback(async (row) => {
        const accepted = await confirm({
            title: 'Estornar confirmação?',
            message: 'A baixa será estornada e o título voltará a ficar em aberto.',
            confirmLabel: 'Estornar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        router.post(
            route('financial.settlements.bulk-reverse'),
            {
                ids: [row.id],
                reason: 'Cancelamento de confirmação',
            },
            { preserveScroll: true },
        );
    }, [confirm]);

    const { selection, tableSelectionProps, confirmBulkCancel, confirmCancel } = useCancelListPage({
        rows: items?.data ?? [],
        cancelRoute: (id) => route('financial.titles.cancel', id),
        bulkCancelRoute: route('financial.titles.bulk-cancel'),
        entityLabel: 'título',
        cancelRowLabel: 'Cancelar título',
        bulkCancelLabel: 'Cancelar títulos',
        getCancelConfirmOptions: () => ({
            title: 'Cancelar título?',
            message: 'O título será marcado como cancelado e permanecerá no histórico.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
        }),
        canCancelRow: (row) => canCancelFinancialTitle(row, status),
    });

    const selectedRows = useMemo(
        () => (items?.data ?? []).filter((row) => selection.ids.includes(row.id)),
        [items?.data, selection.ids],
    );

    const selectionHasDocumentOrigin = selectedRows.some((row) => !isManualFinancialTitle(row));
    const selectionAllowsDirectCancelOrReverse = selection.count > 0 && !selectionHasDocumentOrigin;

    const bulkSettle = () => {
        if (!selection.ids.length) {
            return;
        }

        openModal('settle-bulk', null, { skipReload: true });
    };

    const bulkReverse = async () => {
        const accepted = await confirm({
            title: 'Estornar confirmações em lote?',
            message: 'As baixas dos títulos selecionados serão estornadas.',
            confirmLabel: 'Estornar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        router.post(
            route('financial.settlements.bulk-reverse'),
            {
                ids: selection.ids,
                reason: 'Estorno em lote',
            },
            {
                preserveScroll: true,
                onSuccess: () => selection.clear(),
            },
        );
    };

    const bulkGroup = () => {
        router.post(
            route('financial.titles.bulk-group'),
            { ids: selection.ids },
            {
                preserveScroll: true,
                onSuccess: () => selection.clear(),
            },
        );
    };

    const openTransfer = useCallback(() => openModal('transfer'), [openModal]);

    const handleCalendarMonthChange = useCallback((month) => {
        setCalendarProcessing(true);
        reloadListData(
            {
                ...filters,
                view: 'calendar',
                calendar_month: month,
            },
            listOnly,
            { onFinish: () => setCalendarProcessing(false) },
        );
    }, [filters]);

    const toggleCalendarView = useCallback(() => {
        const next = !calendarView;
        setCalendarView(next);
        reloadListData(
            {
                ...filters,
                view: next ? 'calendar' : 'list',
            },
            listOnly,
        );
    }, [calendarView, filters]);

    const bulkActionsBar = (
        <BulkActionsBarExtended
            count={selection.count}
            onDelete={
                selectionAllowsDirectCancelOrReverse
                    ? () => confirmBulkCancel(selection.ids, selection.clear)
                    : undefined
            }
            onClear={selection.clear}
            deleteLabel="Cancelar títulos"
        >
            <button
                type="button"
                className="rounded-md border border-indigo-200 bg-white px-3 py-1.5 text-[11px] font-medium text-indigo-700 hover:bg-indigo-50 dark:border-indigo-800 dark:bg-indigo-950 dark:text-indigo-200"
                onClick={bulkSettle}
            >
                Baixar selecionados
            </button>
            {selectionAllowsDirectCancelOrReverse && canReverseSettlements ? (
                <button
                    type="button"
                    className="rounded-md border border-amber-200 bg-white px-3 py-1.5 text-[11px] font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200"
                    onClick={bulkReverse}
                >
                    Estornar selecionados
                </button>
            ) : null}
        </BulkActionsBarExtended>
    );

    const columns = useMemo(
        () =>
            buildColumns({
                direction,
                statusCatalog,
                handleShow,
                handleEdit,
                handleSettle,
                handleReverseTitle,
                handleDuplicate,
                handlePrintReceipt,
                handlePrintInvoice,
                handlePrintFiscal,
                handleOpenCommercialDocument: openCommercialDocument,
                openPartnerSearch,
                confirmCancel,
                canCancelRow: (row) => canCancelFinancialTitle(row, status),
                canReverseRow: canReverseSettlements,
                onSelectRow: (direction === 'receivable' || direction === 'payable') && !calendarView ? selectPreview : null,
            }),
        [
            direction,
            statusCatalog,
            handleShow,
            handleEdit,
            handleSettle,
            handleReverseTitle,
            handleDuplicate,
            handlePrintReceipt,
            handlePrintInvoice,
            handlePrintFiscal,
            openCommercialDocument,
            openPartnerSearch,
            confirmCancel,
            status,
            calendarView,
            selectPreview,
            canReverseSettlements,
        ],
    );

    const title =
        direction === 'receivable'
            ? 'Contas a receber'
            : direction === 'payable'
              ? 'Contas a pagar'
              : 'Títulos financeiros';

    const exportHref = route(
        'financial.titles.export',
        Object.fromEntries(new URLSearchParams(url.split('?')[1] ?? '')),
    );

    const activeCreateProps = modal?.type === 'create' ? createFormProps : modalProps;
    const showModalProps = modal?.type === 'show-title' ? modalProps : null;
    const settleModalProps = modal?.type === 'settle-title'
        ? (modalProps ?? (settleRow
            ? {
                ...settlementFormProps,
                title: settleRow,
                defaultAmount: Math.max(
                    0,
                    Number(settleRow.amount ?? 0) - Number(settleRow.paid_amount ?? 0),
                ),
            }
            : null))
        : null;
    const settleBulkModalProps = modal?.type === 'settle-bulk'
        ? {
            ...settlementFormProps,
            bulkTitles: selectedRows,
        }
        : null;
    const duplicateModalProps = modal?.type === 'duplicate' ? modalProps : null;
    const editModalProps = modal?.type === 'edit-title' ? modalProps : null;
    const titleCount = Number(items?.total ?? 0);
    const showInspector = (direction === 'receivable' || direction === 'payable') && !calendarView && previewRow;

    const moreActionItems = useFinancialTitleMoreActionItems({
        direction,
        exportHref,
        selectionCount: selection.count,
        selectedIds: selection.ids,
        selectionHasDocumentOrigin,
        originActionHint: FINANCIAL_TITLE_ORIGIN_HINT,
        onBulkSettle: bulkSettle,
        onBulkReverse: bulkReverse,
        onBulkCancel: () => confirmBulkCancel(selection.ids, selection.clear),
        onTransfer: openTransfer,
        onGroup: bulkGroup,
    });

    return (
        <>
            <ModuleListPage
                title={title}
                importConfig={importConfig}
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                search
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey={`list-columns-financial-titles${direction ? `-${direction}-gc` : ''}`}
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="financial_title"
                kanbanAmountKey="amount"
                cardActions={(row) =>
                    buildFinancialTitleCardActions({
                        row,
                        direction,
                        statusCatalog,
                        handleShow,
                        handleEdit,
                        handleSettle,
                        handleReverseTitle,
                        handleDuplicate,
                        handlePrintReceipt,
                        handlePrintInvoice,
                        handlePrintFiscal,
                        confirmCancel,
                        canCancelRow: (title) => canCancelFinancialTitle(title, status),
                        canReverseRow: canReverseSettlements,
                    })
                }
                onCardClick={handleShow}
                onRowClick={showInspector ? selectPreview : undefined}
                activeRowId={showInspector ? previewId : null}
                beforeTable={null}
                aside={showInspector ? (
                    <ReceivableTitleInspector
                        title={previewRow}
                        direction={direction}
                        statusCatalog={statusCatalog}
                        partnerAging={partnerAging}
                        onShow={handleShow}
                        onSettle={handleSettle}
                        onPrintInvoice={handlePrintInvoice}
                        onPrintReceipt={handlePrintReceipt}
                    />
                ) : null}
                asideLayout="grid"
                renderCard={(row) => (
                    <DefaultKanbanCardBody
                        row={row}
                        amountKey="amount"
                        title={financialTitleDescriptor(row)}
                        badge={(
                            <span className="rounded-full bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                {financialTitleKindLabel(row)}
                            </span>
                        )}
                    />
                )}
                moreActions={moreActionItems}
                toolbarExtra={
                    <>
                        {direction === 'receivable' ? (
                            <SecondaryButton type="button" onClick={toggleCalendarView}>
                                <Icon name={calendarView ? 'list' : 'calendar'} className="mr-1.5" />
                                {calendarView ? 'Ver listagem' : 'Ver calendário'}
                            </SecondaryButton>
                        ) : null}
                    </>
                }
                hideTable={direction === 'receivable' && calendarView}
                valueSummary={valueSummary}
                topContent={(
                    <>
                        <FinancialTitleSummaryCards
                            summary={summary}
                            filters={filters}
                            listOnly={listOnly}
                            direction={direction}
                        />
                        {direction === 'receivable' && calendarView && calendar ? (
                            <FinancialTitleDueCalendar
                                calendar={calendar}
                                processingMonth={calendarProcessing}
                                onMonthChange={handleCalendarMonthChange}
                                onShowTitle={(row) => handleShow({ id: row.id })}
                                onSettleTitle={(row) => handleSettle({ id: row.id, ...row })}
                            />
                        ) : null}
                    </>
                )}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo título</ListModalOpenButton>}
            />

            <ListCreateModalOverlay
                modal={modal?.type === 'create' ? modal : null}
                modalProps={activeCreateProps}
                title="Novo título financeiro"
                onClose={handleCloseModal}
            >
                {(props, onClose) => <FinancialTitleCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListCreateModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'duplicate' ? modal : null}
                modalProps={duplicateModalProps ?? createFormProps}
                when="duplicate"
                title="Duplicar título"
                onClose={handleCloseModal}
            >
                {(props, onClose) => <FinancialTitleCreateForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'edit-title' ? modal : null}
                modalProps={editModalProps}
                when="edit-title"
                title="Editar título"
                recordKey="title"
                onClose={handleCloseModal}
            >
                {(props, onClose) => <FinancialTitleEditForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'show-title' ? modal : null}
                modalProps={showModalProps}
                when="show-title"
                title="Detalhe do título"
                recordKey="title"
                size="fullscreen"
                onClose={handleCloseModal}
            >
                {(props, onClose) => (
                    <FinancialTitleShowPanel
                        {...props}
                        statusCatalog={statusCatalog}
                        onClose={onClose}
                        onOpenCommercialDocument={openCommercialDocument}
                        onSettle={handleSettle}
                        onEdit={handleEdit}
                        onDuplicate={handleDuplicate}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'settle-title' ? modal : null}
                modalProps={settleModalProps ?? settlementFormProps}
                when="settle-title"
                title={direction === 'payable' ? 'Confirmar pagamento' : 'Confirmar recebimento'}
                recordKey="title"
                onClose={handleCloseModal}
            >
                {(props, onClose) => (
                    <SettlementForm
                        {...settlementFormProps}
                        {...props}
                        lockTitle
                        submitLabel={direction === 'payable' ? 'Confirmar pagamento' : 'Confirmar recebimento'}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'settle-bulk' ? modal : null}
                modalProps={settleBulkModalProps ?? settlementFormProps}
                when="settle-bulk"
                title={direction === 'payable' ? 'Confirmar pagamentos' : 'Confirmar recebimentos'}
                onClose={handleCloseModal}
            >
                {(props, onClose) => (
                    <SettlementForm
                        {...settlementFormProps}
                        {...props}
                        bulkTitles={selectedRows}
                        submitLabel={direction === 'payable' ? 'Confirmar pagamentos' : 'Confirmar recebimentos'}
                        onCancel={onClose}
                        onSuccess={() => {
                            selection.clear();
                            onClose();
                        }}
                    />
                )}
            </ListModalOverlay>

            <ListModalOverlay
                modal={modal?.type === 'transfer' ? modal : null}
                modalProps={transferFormProps}
                when="transfer"
                title="Transferência entre contas"
                onClose={handleCloseModal}
            >
                {(_, onClose) => (
                    <FinancialTransferModal
                        {...transferFormProps}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListModalOverlay>

            <CommercialDocumentOriginModal state={originModal} onClose={closeCommercialDocument} />

            {(direction === 'receivable' || direction === 'payable') && (
                <FinancialTitleListAssistant
                    direction={direction}
                    search={filters?.search ?? ''}
                    tql={filters?.tql ?? ''}
                    summaryCard={filters?.summary_card ?? ''}
                    financialTitleId={modal?.recordId ?? previewId}
                    onApplyFilter={(tql) => reloadListData({ tql, page: 1 }, listOnly)}
                    onReloadList={() => reloadListData({}, listOnly)}
                    onOpenRecord={(id) => handleShow({ id })}
                />
            )}
        </>
    );
}
