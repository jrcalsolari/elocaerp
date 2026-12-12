import BillingCalendarGrid from '@/Components/Fiscal/BillingCalendarGrid';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import BulkActionsBarExtended from '@/Components/BulkActionsBarExtended';
import CommercialDocumentOriginModal from '@/Components/CommercialDocumentOriginModal';
import CompactFormModal from '@/Components/CompactFormModal';
import { useConfirm } from '@/Components/ConfirmDialog';
import ListRecordLink from '@/Components/ListRecordLink';
import ModuleListPage from '@/Components/ModuleListPage';
import ResizableSplit from '@/Components/ResizableSplit';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { ICONS } from '@/config/icons';
import StatusBadge from '@/Components/StatusBadge';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import Icon from '@/Components/Icon';
import {
    billingCycleStatusLabels,
    billingCycleStatusTones,
    commercialDocumentStatusLabels,
} from '@/config/constants';
import { useCommercialDocumentOrigin } from '@/hooks/useCommercialDocumentOrigin';
import { usePermission } from '@/hooks/usePermission';
import BillingCycleShowPanel from '@/Pages/Fiscal/Billing/Partials/BillingCycleShowPanel';
import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import { fiscalScreenItems } from '@/Pages/Fiscal/Partials/FiscalScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { formatDateTime, toCalendarDateInput } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { useCallback, useMemo, useState } from 'react';

const listOnly = ['cycles', 'items', 'filters', 'summary', 'valueSummary', 'tqlSchema', 'fieldLabels', 'calendar', 'calendarMonth', 'kanban'];
const monthOnly = [...listOnly, 'dashboard'];

const formatDate = (value) => (value ? new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR') : '—');

const billingFrequencyLabels = {
    '1 day': 'Diário',
    '7 days': 'Semanal',
    '15 days': 'Quinzenal',
    '20 days': 'A cada 20 dias',
    '1 month': 'Mensal',
    '2 months': 'Bimestral',
    '3 months': 'Trimestral',
    '6 months': 'Semestral',
    '1 year': 'Anual',
};

const BillableIndicator = ({ row }) => {
    if (row.billable) {
        return (
            <span className="inline-flex items-center gap-1 text-xs text-emerald-700 dark:text-emerald-300" title="Faturável">
                <Icon name="circle-check" className="text-[10px]" />
                Sim
            </span>
        );
    }

    return (
        <span
            className="inline-flex items-center gap-1 text-xs text-amber-700 dark:text-amber-300"
            title={row.blocking_reason || 'Não faturável'}
        >
            <Icon name="circle-xmark" className="text-[10px]" />
            Não
        </span>
    );
};

export default function Index({
    cycles,
    items,
    filters,
    summary,
    valueSummary = null,
    tqlSchema,
    fieldLabels,
    calendar,
    calendarMonth,
    kanban = null,
    dashboard = null,
}) {
    const paginator = cycles ?? items;
    const rows = paginator?.data ?? [];
    const confirm = useConfirm();
    const { can } = usePermission();
    const canInvoice = can('fiscal.billing.invoice');
    const [view, setView] = useState('calendar');
    const [processingMonth, setProcessingMonth] = useState(false);
    const [selectedIds, setSelectedIds] = useState([]);
    const [showCycle, setShowCycle] = useState(null);
    const [calendarFocusDate, setCalendarFocusDate] = useState(null);
    const [calendarMaximized, setCalendarMaximized] = useState(false);
    const { originModal, openCommercialDocument, closeCommercialDocument } = useCommercialDocumentOrigin();
    const { openTab } = useWorkspaceTabs();

    const reloadMonth = (month) => {
        setProcessingMonth(true);
        reloadListData({ ...filters, month }, monthOnly, {
            onFinish: () => setProcessingMonth(false),
        });
    };

    const goToToday = () => {
        const today = new Date();
        const month = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`;
        const date = toCalendarDateInput(today);
        setView('calendar');
        setCalendarFocusDate(date);
        setProcessingMonth(true);
        reloadListData({ ...filters, month }, monthOnly, {
            onFinish: () => setProcessingMonth(false),
        });
    };

    const toggleRow = (id) => {
        setSelectedIds((current) => (current.includes(id) ? current.filter((item) => item !== id) : [...current, id]));
    };

    const toggleAll = () => {
        const billableIds = rows.filter((row) => row.billable && row.status === 'pending').map((row) => row.id);

        if (selectedIds.length === billableIds.length) {
            setSelectedIds([]);
        } else {
            setSelectedIds(billableIds);
        }
    };

    const handleGenerate = async (row) => {
        const accepted = await confirm({
            title: 'Faturar ciclo?',
            message: [
                `Ciclo ${row.cycle_number ?? ''}`.trim(),
                row.customer?.name ? `Cliente: ${row.customer.name}` : null,
                row.amount != null ? `Valor: ${formatMoney(row.amount)}` : null,
                '',
                'Gerar título financeiro deste ciclo?',
            ].filter((line) => line !== null).join('\n'),
            confirmLabel: 'Faturar',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.billing.generate', row.id), {}, { preserveScroll: true });
    };

    const handleBulkGenerate = async () => {
        if (!selectedIds.length) {
            return;
        }

        const selectedRows = rows.filter((row) => selectedIds.includes(row.id));
        const total = selectedRows.reduce((sum, row) => sum + Number(row.amount ?? 0), 0);
        const accepted = await confirm({
            title: 'Faturar ciclos selecionados?',
            message: `Processar ${selectedIds.length} ciclo(s) / gerar títulos?${total > 0 ? `\nTotal: ${formatMoney(total)}` : ''}`,
            confirmLabel: 'Faturar',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.billing.bulk-generate'), { ids: selectedIds }, {
            preserveScroll: true,
            onSuccess: () => setSelectedIds([]),
        });
    };

    const handleProcessRecurring = async () => {
        const pendingCount = summary?.generate_month?.count ?? 0;
        const accepted = await confirm({
            title: 'Processar faturamento?',
            message: pendingCount > 0
                ? `Processar ${pendingCount} ciclo(s) do período / gerar títulos?`
                : 'Processar faturamento recorrente e gerar títulos dos ciclos elegíveis?',
            confirmLabel: 'Processar',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.billing.process-recurring'), {}, { preserveScroll: true });
    };

    const openTitle = (row) => {
        if (!row.financial_title?.id) {
            return;
        }

        queueWorkspaceModal({
            routeName: 'financial.titles.receivable',
            type: 'show-title',
            recordId: row.financial_title.id,
        });
        router.visit(workspacePathname(route('financial.titles.receivable')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const openPartnerSearch = (name) => {
        if (!name) {
            return;
        }

        openTab({ route: 'partners.index' });
        router.visit(workspacePathname(route('partners.index')), {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => reloadListData({ search: name }),
        });
    };

    const openCycleShow = useCallback((row) => {
        setShowCycle(row);
    }, []);

    const siblingCycles = useMemo(() => {
        if (!showCycle?.commercial_document_id) {
            return [];
        }

        return rows.filter(
            (row) => row.commercial_document_id === showCycle.commercial_document_id && row.id !== showCycle.id,
        );
    }, [rows, showCycle]);

    const buildRowActions = (row) => {
        const actions = [
            {
                key: 'show',
                label: 'Ver detalhe',
                icon: 'eye',
                onClick: () => openCycleShow(row),
            },
        ];

        if (row.document) {
            actions.push({
                key: 'rental',
                label: 'Abrir locação',
                icon: 'file-signature',
                onClick: () => openCommercialDocument(row.document),
            });
        }

        if (canInvoice && row.billable && row.status === 'pending') {
            actions.push({
                key: 'generate',
                label: 'Faturar',
                icon: 'file-invoice-dollar',
                onClick: () => handleGenerate(row),
            });
        }

        if (row.financial_title) {
            actions.push({
                key: 'title',
                label: 'Abrir título',
                icon: 'money-bill',
                onClick: () => openTitle(row),
            });
        }

        return actions;
    };

    const columns = [
        {
            key: 'cycle_number',
            label: 'Ciclo',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openCycleShow(row)}>
                    {row.cycle_number ?? '—'}
                </ListRecordLink>
            ),
        },
        {
            key: 'document',
            label: 'Locação',
            render: (row) => (
                row.document ? (
                    <ListRecordLink onClick={() => openCommercialDocument(row.document)}>
                        {row.document.number || `#${row.commercial_document_id}`}
                    </ListRecordLink>
                ) : `#${row.commercial_document_id}`
            ),
        },
        {
            key: 'customer',
            label: 'Cliente',
            render: (row) => row.customer?.name ? (
                <button
                    type="button"
                    onClick={() => openPartnerSearch(row.customer.name)}
                    className="text-left text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                >
                    {row.customer.name}
                </button>
            ) : '—',
        },
        {
            key: 'branch',
            label: 'Filial',
            render: (row) => row.document?.branch?.name || '—',
        },
        {
            key: 'period',
            label: 'Período',
            sortable: true,
            render: (row) => `${formatDate(row.period_start)} — ${formatDate(row.period_end)}`,
        },
        {
            key: 'generate_date',
            label: 'Gerar em',
            sortable: true,
            render: (row) => formatDate(row.generate_date),
        },
        {
            key: 'due_date',
            label: 'Vencimento',
            sortable: true,
            render: (row) => formatDate(row.due_date),
        },
        {
            key: 'amount',
            money: true,
            label: 'Valor',
            sortable: true,
            render: (row) => formatMoney(row.amount),
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => (
                <StatusBadge entityType="billing_cycle" value={row.status} labels={billingCycleStatusLabels} tones={billingCycleStatusTones} />
            ),
        },
        {
            key: 'billable',
            label: 'Faturável',
            render: (row) => <BillableIndicator row={row} />,
        },
        {
            key: 'document_status',
            label: 'Situação locação',
            defaultVisible: false,
            render: (row) => (
                <StatusBadge
                    entityType="rental"
                    value={row.document?.status}
                    labels={commercialDocumentStatusLabels}
                    tones={{}}
                />
            ),
        },
        {
            key: 'sales_channel',
            label: 'Canal',
            defaultVisible: false,
            render: (row) => row.document?.sales_channel?.name || '—',
        },
        {
            key: 'financial_title',
            label: 'Título',
            defaultVisible: false,
            render: (row) => row.financial_title ? (
                <button
                    type="button"
                    className="text-indigo-600 hover:underline dark:text-indigo-400"
                    onClick={() => openTitle(row)}
                >
                    {row.financial_title.description || 'Ver título'}
                </button>
            ) : '—',
        },
        {
            key: 'fiscal_document',
            label: 'NF',
            defaultVisible: false,
            render: (row) => row.financial_title?.fiscal_document?.number || '—',
        },
        {
            key: 'billing_frequency',
            label: 'Frequência',
            defaultVisible: false,
            render: (row) => billingFrequencyLabels[row.billing_frequency] ?? row.billing_frequency ?? '—',
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        {
            key: 'actions',
            label: '',
            render: (row) => <TableRowActionsMenu items={buildRowActions(row)} />,
        },
    ];

    const exportHref = route('fiscal.billing.export', {
        search: filters.search,
        tql: filters.tql,
        summary_card: filters.summary_card,
        month: filters.month ?? calendarMonth,
    });

    const bulkActionsBar = (
        <BulkActionsBarExtended
            count={selectedIds.length}
            onClear={() => setSelectedIds([])}
            deleteLabel="Faturar selecionados"
            onDelete={canInvoice ? handleBulkGenerate : undefined}
        />
    );

    const headerActions = (
        <div className="flex flex-wrap items-center gap-2">
            <SecondaryButton type="button" icon={ICONS.today} onClick={goToToday}>
                Hoje
            </SecondaryButton>
            <SecondaryButton
                type="button"
                icon={view === 'calendar' ? ICONS.list : ICONS.calendar}
                onClick={() => setView((current) => (current === 'calendar' ? 'list' : 'calendar'))}
            >
                {view === 'calendar' ? 'Ver listagem' : 'Ver calendário'}
            </SecondaryButton>
            {canInvoice && (
                <PrimaryButton
                    type="button"
                    icon="rotate"
                    onClick={handleProcessRecurring}
                >
                    Processar faturamento
                </PrimaryButton>
            )}
        </div>
    );

    return (
        <>
            <ModuleListPage
                title="Faturamento"
                topContent={<FiscalEmissionSetupAlert documentType="nfse" className="mb-4" />}
                columns={columns}
                paginator={paginator}
                paginatorKey={cycles ? 'cycles' : 'items'}
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar locação, cliente ou ciclo..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-fiscal-billing"
                exportHref={exportHref}
                moreActions={fiscalScreenItems('fiscal.billing.index')}
                headerActions={headerActions}
                kanban={kanban}
                kanbanEnabled={view === 'list'}
                kanbanEntity="billing_cycle"
                kanbanAmountKey="amount"
                cardActions={buildRowActions}
                onCardClick={(row) => openCycleShow(row)}
                bulkActions={bulkActionsBar}
                emptyTitle="Nenhum ciclo de faturamento"
                hideTable={view === 'calendar'}
                valueSummary={valueSummary}
                onRowClick={(row) => openCycleShow(row)}
                aside={view === 'list' ? logisticsDashboardAside(dashboard, 'w-full') : null}
                asideLayout="grid"
                tableSelectionProps={{
                    selectable: true,
                    selectedIds,
                    onToggleRow: toggleRow,
                    onToggleAll: toggleAll,
                    rowId: (row) => row.id,
                    isAllSelected: selectedIds.length > 0
                        && rows.filter((row) => row.billable && row.status === 'pending').every((row) => selectedIds.includes(row.id)),
                    isIndeterminate: selectedIds.length > 0
                        && !rows.filter((row) => row.billable && row.status === 'pending').every((row) => selectedIds.includes(row.id)),
                }}
                topContent={(
                    <div className="flex flex-col">
                        {!(view === 'calendar' && calendarMaximized) && logisticsDashboardTop(dashboard, { filters, listOnly })}
                        {view === 'calendar' && (
                            <ResizableSplit
                                storageKey="list-columns-fiscal-billing-calendar"
                                maximized={calendarMaximized}
                                onMaximizedChange={setCalendarMaximized}
                                left={(
                                    <BillingCalendarGrid
                                        compact
                                        calendar={calendar}
                                        processingMonth={processingMonth}
                                        onMonthChange={reloadMonth}
                                        focusDate={calendarFocusDate}
                                        onOpenRental={(documentId) => {
                                            const doc = rows.find((row) => row.document?.id === documentId)?.document
                                                ?? calendar?.items?.find((item) => item.document_id === documentId);

                                            if (doc?.id) {
                                                openCommercialDocument(typeof doc === 'object' && doc.number !== undefined
                                                    ? doc
                                                    : { id: documentId, type: 'rental' });
                                            }
                                        }}
                                        onShowCycle={(item) => {
                                            const full = rows.find((row) => row.id === item.id);

                                            setShowCycle(full ?? item);
                                        }}
                                        canInvoice={canInvoice}
                                        onGenerate={(item) => handleGenerate(item)}
                                    />
                                )}
                                right={logisticsDashboardAside(dashboard, 'w-full')}
                            />
                        )}
                    </div>
                )}
            />

            <CompactFormModal
                show={Boolean(showCycle)}
                onClose={() => setShowCycle(null)}
                title={showCycle ? `Ciclo ${showCycle.cycle_number}` : ''}
                maxWidth="2xl"
                zIndex={210}
                tourOverlay="show"
            >
                {showCycle ? (
                    <BillingCycleShowPanel
                        cycle={showCycle}
                        siblingCycles={siblingCycles}
                        onClose={() => setShowCycle(null)}
                    />
                ) : null}
            </CompactFormModal>

            <CommercialDocumentOriginModal
                state={originModal}
                onClose={closeCommercialDocument}
            />
            <SpecListAssistant
                route="fiscal.billing.index"
                recordType="billing_cycle"
                recordId={showCycle?.id ?? null}
                selectedIds={selectedIds}
                entityType="billing_cycle"
                title="Assistente de faturamento"
                subtitle="Ciclos a faturar, vencimentos e bloqueios"
                suggestions={['O que está pronto para faturar este mês?', 'Quais ciclos vencidos ainda não têm título?', 'Por que estes ciclos estão bloqueados?']}
                emptyHint="Pergunte o que faturar, o que está bloqueado e quanto vence no período."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ ...filters, tql, page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => {
                    const cycle = rows.find((row) => row.id === id);
                    if (cycle) {
                        openCycleShow(cycle);
                    }
                }}
                columnStorageKey="list-columns-fiscal-billing"
                tableColumns={columns}
            />
        </>
    );
}
