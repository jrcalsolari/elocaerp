import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import AttachmentManager from '@/Components/AttachmentManager';
import { useConfirm } from '@/Components/ConfirmDialog';
import { usePermission } from '@/hooks/usePermission';
import Icon from '@/Components/Icon';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import {
    RecordShowHero,
    RECORD_SHOW_THEMES,
    ShowDetailField,
    ShowFieldGrid,
    ShowMetricCard,
    ShowNotice,
    ShowSection,
    ShowSideCard,
} from '@/Components/RecordShow';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    financialTitleStatusLabels,
    financialTitleStatusTones,
    fiscalDocumentTypeLabels,
} from '@/config/constants';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import FinancialTitleRelatedLinks from '@/Pages/Financial/Titles/Partials/FinancialTitleRelatedLinks';
import { commercialDocumentLinkLabel } from '@/utils/commercialDocumentLink';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import {
    formatDate,
    toCalendarDateInput,
    formatDateTime,
    isCalendarDateBefore,
    isCalendarDateToday,
    parseCalendarDate,
    startOfCalendarDay,
} from '@/utils/datetime';
import { financialTitleDescriptor } from '@/utils/financialTitleDisplay';
import { FINANCIAL_TITLE_SETTLEMENT_ORIGIN_HINT, isManualFinancialTitle } from '@/utils/financialTitleOrigin';
import { relation } from '@/utils/model';
import { formatMoney } from '@/utils/money';
import {
    canQuickSettle,
    titleFinancialAccountId,
    titlePaymentMethodId,
} from '@/utils/settlementDefaults';

function displayStatus(title) {
    if (!title) {
        return 'open';
    }

    if (['open', 'partial'].includes(title.status) && title.due_date && isCalendarDateBefore(title.due_date)) {
        return 'overdue';
    }

    return title.status;
}

function calendarDayDiff(value) {
    const date = startOfCalendarDay(parseCalendarDate(value));
    const today = startOfCalendarDay(new Date());

    if (!date || !today) {
        return null;
    }

    return Math.round((date.getTime() - today.getTime()) / 86_400_000);
}

function heroKey(status, dueDate) {
    if (status === 'overdue') {
        return 'overdue';
    }

    if (status === 'paid' || status === 'cancelled' || status === 'partial') {
        return status;
    }

    if (dueDate && isCalendarDateToday(dueDate)) {
        return 'due_today';
    }

    return 'open';
}

function dueCopy(status, dueDate) {
    if (!dueDate || status === 'cancelled') {
        return null;
    }

    if (status === 'paid') {
        return { label: `Vencimento ${formatDate(dueDate)}`, tone: 'neutral' };
    }

    const days = calendarDayDiff(dueDate);

    if (days === null) {
        return { label: formatDate(dueDate), tone: 'neutral' };
    }

    if (days < 0) {
        const overdue = Math.abs(days);

        return {
            label: overdue === 1 ? 'Venceu ontem' : `Venceu há ${overdue} dias`,
            tone: 'danger',
        };
    }

    if (days === 0) {
        return { label: 'Vence hoje', tone: 'warning' };
    }

    if (days === 1) {
        return { label: 'Vence amanhã', tone: 'warning' };
    }

    return { label: `Vence em ${days} dias`, tone: 'neutral' };
}

function formatCustomFieldValue(value) {
    if (typeof value === 'boolean') {
        return value ? 'Sim' : 'Não';
    }

    return value === null || value === undefined || value === '' ? '—' : String(value);
}

export default function FinancialTitleShowPanel({
    title,
    statusCatalog = null,
    customFieldDefinitions = [],
    onClose,
    onOpenCommercialDocument,
    onSettle,
    onEdit,
    onDuplicate,
}) {
    const confirm = useConfirm();
    const { can } = usePermission();
    const { open: openPrintPreview } = usePrintPreview();
    const { openTab } = useWorkspaceTabs();
    const [activeTab, setActiveTab] = useState('resumo');
    const [reversingId, setReversingId] = useState(null);
    const [reverseReason, setReverseReason] = useState('');
    const [reverseError, setReverseError] = useState('');

    const statusMeta = {
        labels: statusCatalog?.labels ?? financialTitleStatusLabels,
        tones: statusCatalog?.tones ?? financialTitleStatusTones,
        settledKeys: statusCatalog?.settledKeys ?? ['paid'],
        cancelledKeys: statusCatalog?.cancelledKeys ?? ['cancelled'],
        openForSettlementKeys: statusCatalog?.openForSettlementKeys ?? ['open', 'partial'],
    };

    const customFieldEntries = (customFieldDefinitions ?? [])
        .map((definition) => ({
            label: definition.label,
            value: title?.custom_fields?.[definition.key],
        }))
        .filter((entry) => entry.value !== undefined && entry.value !== null && entry.value !== '');

    const amount = Number(title?.amount ?? 0);
    const paid = Number(title?.paid_amount ?? 0);
    const remaining = Math.max(0, amount - paid);
    const percent = amount > 0 ? Math.min(100, Math.round((paid / amount) * 100)) : 0;
    const status = displayStatus(title);
    const theme = heroKey(status, title?.due_date);
    const due = dueCopy(status, title?.due_date);
    const isReceivable = title?.type === 'receivable';
    const isManual = isManualFinancialTitle(title);
    // QA2-FIN-006 (RN-FIN-03/04): o painel pede o motivo, então a baixa de título de documento também pode ser estornada.
    const canReverse = can('financial.settlements.delete');

    const commercialDocument = relation(title, 'commercialDocument');
    const billingCycle = relation(title, 'billingCycle');
    const chartOfAccount = relation(title, 'chartOfAccount');
    const costCenter = relation(title, 'costCenter');
    const paymentMethod = relation(title, 'paymentMethod');
    const fiscalDocuments = title?.authorized_fiscal_documents ?? [];
    const settlements = title?.settlements ?? [];
    const bankSlips = title?.bank_slips ?? [];
    const currentSlip = bankSlips.find((slip) => slip.is_current) ?? bankSlips[0] ?? null;
    const cnabOccurrences = title?.cnab_occurrences ?? [];
    const activeSettlements = settlements.filter((item) => !item.reversal);

    const canSettle = statusMeta.openForSettlementKeys.includes(title?.status) && remaining > 0;
    const quickSettleReady = canQuickSettle(title);
    const canEdit = !statusMeta.settledKeys.includes(title?.status) && !statusMeta.cancelledKeys.includes(title?.status);
    const canReceipt = paid > 0;
    const canInvoice = Boolean(commercialDocument);
    const canBoleto = isReceivable && title?.status !== 'cancelled';

    const statusHistory = useMemo(() => {
        if (!title) {
            return [];
        }

        return [
            {
                at: title.created_at,
                label: 'Em aberto',
                detail: 'Título criado',
                tone: 'open',
            },
            ...settlements.flatMap((settlement) => {
                const events = [
                    {
                        at: settlement.settled_at,
                        label: 'Confirmado',
                        detail: `Baixa de ${formatMoney(settlement.amount)}`,
                        tone: 'paid',
                    },
                ];

                if (settlement.reversal) {
                    events.push({
                        at: settlement.reversal.reversed_at,
                        label: 'Estornado',
                        detail: settlement.reversal.reason ?? 'sem motivo',
                        tone: 'overdue',
                    });
                }

                return events;
            }),
        ].sort((a, b) => new Date(a.at) - new Date(b.at));
    }, [settlements, title]);

    const tabs = useMemo(() => [
        { id: 'resumo', label: 'Resumo', icon: 'circle-info' },
        { id: 'baixas', label: 'Baixas', icon: 'money-bill-transfer', badge: settlements.length },
        ...(isReceivable ? [{ id: 'cnab', label: 'CNAB', icon: 'barcode', badge: cnabOccurrences.length || (currentSlip ? 1 : 0) }] : []),
        { id: 'historico', label: 'Histórico', icon: 'clock', badge: statusHistory.length },
        { id: 'vinculos', label: 'Vínculos', icon: 'link' },
        { id: 'anexos', label: 'Anexos', icon: 'paperclip', badge: title?.attachments?.length ?? 0 },
    ], [cnabOccurrences.length, currentSlip, isReceivable, settlements.length, statusHistory.length, title?.attachments?.length]);

    if (!title) {
        return null;
    }

    const reloadShow = () => {
        if (onClose && title.id) {
            reloadModalProps({ _modal: 'show-title', _record: title.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    const printReceipt = () => {
        openPrintPreview(
            absoluteRoute('financial.titles.receipt.print', title.id),
            `Recibo — ${title.description ?? 'Pagamento'}`,
        );
    };

    const printInvoice = () => {
        openPrintPreview(
            absoluteRoute('financial.titles.invoice', title.id),
            `Fatura — ${title.description ?? title.id}`,
        );
    };

    const printBoleto = () => {
        openPrintPreview(
            absoluteRoute('financial.boletos.index', { ids: title.id, print: 1 }),
            'Boleto',
        );
    };

    const printFiscal = (doc) => {
        const typeLabel = fiscalDocumentTypeLabels[doc.type] ?? 'Nota fiscal';

        openPrintPreview(
            absoluteRoute('fiscal.documents.print', doc.id),
            `Imprimir ${typeLabel}`,
        );
    };

    const handleReverse = async (settlement) => {
        const reason = reverseReason.trim();

        if (reason.length < 3) {
            setReverseError('Informe um motivo com pelo menos 3 caracteres.');
            return;
        }

        const accepted = await confirm({
            title: 'Estornar esta baixa?',
            message: `A confirmação de ${formatMoney(settlement.amount)} será estornada e o título voltará ao saldo anterior.`,
            confirmLabel: 'Estornar',
        });

        if (!accepted) {
            return;
        }

        router.post(route('financial.settlements.reverse', settlement.id), { reason }, {
            preserveScroll: true,
            onSuccess: () => {
                setReversingId(null);
                setReverseReason('');
                setReverseError('');
                reloadShow();
            },
            onError: (errors) => setReverseError(errors.reason ?? errors.reverse ?? 'Não foi possível estornar a baixa.'),
        });
    };

    const handleQuickSettle = async () => {
        if (!quickSettleReady || !title?.id) {
            onSettle?.(title);
            return;
        }

        const accepted = await confirm({
            title: isReceivable ? 'Confirmar recebimento total?' : 'Confirmar pagamento total?',
            message: `Registrar ${formatMoney(remaining)} hoje com a forma de pagamento padrão do título.`,
            confirmLabel: isReceivable ? 'Receber agora' : 'Pagar agora',
            cancelLabel: 'Ajustar baixa',
        });

        if (!accepted) {
            onSettle?.(title);
            return;
        }

        router.post(route('financial.settlements.store'), {
            financial_title_id: title.id,
            amount: remaining,
            payment_method_id: titlePaymentMethodId(title),
            financial_account_id: titleFinancialAccountId(title),
            settled_at: toCalendarDateInput(),
            notes: isReceivable ? 'Recebimento rápido' : 'Pagamento rápido',
            ...(onClose && title.id ? { _modal: 'show-title', _record: title.id } : {}),
        }, {
            preserveScroll: true,
            onSuccess: reloadShow,
        });
    };

    const typeLabel = isReceivable ? 'Conta a receber' : 'Conta a pagar';
    const remainLabel = isReceivable ? 'Saldo a receber' : 'Saldo a pagar';
    const settleLabel = isReceivable ? 'Confirmar recebimento' : 'Confirmar pagamento';
    const heroAmount = status === 'paid' || status === 'cancelled' ? amount : remaining;
    const heroAmountLabel = status === 'paid'
        ? (isReceivable ? 'Valor recebido' : 'Valor pago')
        : remainLabel;

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={theme}
                eyebrow={typeLabel}
                eyebrowIcon={isReceivable ? 'arrow-down' : 'arrow-up'}
                title={financialTitleDescriptor(title)}
                badge={(
                    <StatusBadge
                        entityType="financial_title"
                        value={status}
                        labels={statusMeta.labels}
                        tones={statusMeta.tones}
                        size="lg"
                    />
                )}
                chips={[
                    title.installment != null && title.installments_total != null
                        ? `Parcela ${title.installment}/${title.installments_total}`
                        : null,
                    !isManual ? 'Origem documento' : null,
                ].filter(Boolean)}
                meta={[
                    title.partner?.name && (
                        <span className="inline-flex items-center gap-1.5">
                            <Icon name="user" className="text-[10px] opacity-70" />
                            {title.partner.name}
                        </span>
                    ),
                    <span className="inline-flex items-center gap-1.5">
                        <Icon name="calendar" className="text-[10px] opacity-70" />
                        Criado em {formatDateTime(title.created_at)}
                    </span>,
                ]}
                amount={formatMoney(heroAmount)}
                amountLabel={heroAmountLabel}
                amountHint={due?.label}
                amountHintClassName={
                    due?.tone === 'danger'
                        ? 'text-rose-600 dark:text-rose-300'
                        : due?.tone === 'warning'
                            ? 'text-amber-700 dark:text-amber-300'
                            : ''
                }
                progress={{
                    startLabel: `Pago ${formatMoney(paid)}`,
                    endLabel: `Saldo ${formatMoney(remaining)}`,
                    percent,
                }}
                actions={[
                    canSettle && {
                        key: 'settle',
                        label: quickSettleReady
                            ? (isReceivable ? 'Receber valor total hoje' : 'Pagar valor total hoje')
                            : settleLabel,
                        icon: 'check',
                        variant: 'primary',
                        onClick: quickSettleReady ? handleQuickSettle : () => onSettle?.(title),
                    },
                    canEdit && { key: 'edit', label: 'Editar', icon: 'pen', onClick: () => onEdit?.(title) },
                    canReceipt && { key: 'receipt', label: 'Recibo', icon: 'receipt', menu: true, section: 'Imprimir', onClick: printReceipt },
                    canInvoice && { key: 'invoice', label: 'Fatura', icon: 'file-lines', menu: true, section: 'Imprimir', onClick: printInvoice },
                    canBoleto && { key: 'boleto', label: 'Boleto', icon: 'barcode', menu: true, section: 'Imprimir', onClick: printBoleto },
                    ...fiscalDocuments.map((doc) => ({
                        key: `fiscal-${doc.id}`,
                        label: `${fiscalDocumentTypeLabels[doc.type] ?? 'Nota fiscal'}${doc.number ? ` ${doc.number}` : ''}`,
                        icon: 'file-invoice',
                        menu: true,
                        section: 'Imprimir',
                        onClick: () => printFiscal(doc),
                    })),
                    { key: 'duplicate', label: 'Duplicar', icon: 'copy', menu: true, onClick: () => onDuplicate?.(title) },
                ]}
            />

            <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_300px]">
                <div className="min-w-0">
                    <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab} sticky={false}>
                        {activeTab === 'resumo' && (
                            <div className="space-y-4 pt-4">
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                                    <ShowMetricCard label="Valor líquido" value={formatMoney(amount)} tone="accent" />
                                    <ShowMetricCard
                                        label={isReceivable ? 'Recebido' : 'Pago'}
                                        value={formatMoney(paid)}
                                        hint={activeSettlements.length === 1 ? '1 baixa' : `${activeSettlements.length} baixas`}
                                        tone={paid > 0 ? 'positive' : 'neutral'}
                                    />
                                    <ShowMetricCard
                                        label="Saldo"
                                        value={formatMoney(remaining)}
                                        tone={remaining > 0 && status === 'overdue' ? 'danger' : remaining > 0 ? 'warning' : 'positive'}
                                    />
                                    <ShowMetricCard
                                        label="Vencimento"
                                        value={formatDate(title.due_date)}
                                        hint={due?.label}
                                        tone={due?.tone === 'danger' ? 'danger' : due?.tone === 'warning' ? 'warning' : 'neutral'}
                                    />
                                </div>

                                <ShowSection title="Composição" icon="calculator">
                                    <ShowFieldGrid columns={3}>
                                        <ShowDetailField label="Valor bruto" value={formatMoney(title.gross_amount ?? title.amount)} />
                                        <ShowDetailField label="Juros" value={formatMoney(title.interest_amount)} />
                                        <ShowDetailField label="Desconto" value={formatMoney(title.discount_amount)} />
                                        <ShowDetailField label="Retenção" value={formatMoney(title.withholding_amount)} />
                                        <ShowDetailField label="Emissão" value={formatDate(title.issue_date)} />
                                        <ShowDetailField label="Competência" value={formatDate(title.competence_date)} />
                                    </ShowFieldGrid>
                                </ShowSection>

                                {title.notes && (
                                    <ShowNotice tone="info" icon="note-sticky" title="Observações">
                                        <span className="whitespace-pre-wrap">{title.notes}</span>
                                    </ShowNotice>
                                )}

                                {customFieldEntries.length > 0 && (
                                    <ShowSection title="Campos extras" icon="sliders">
                                        <ShowFieldGrid columns={2}>
                                            {customFieldEntries.map((entry) => (
                                                <ShowDetailField
                                                    key={entry.label}
                                                    label={entry.label}
                                                    value={formatCustomFieldValue(entry.value)}
                                                />
                                            ))}
                                        </ShowFieldGrid>
                                    </ShowSection>
                                )}
                            </div>
                        )}

                        {activeTab === 'baixas' && (
                            <div className="space-y-3 pt-4">
                                {settlements.length === 0 ? (
                                    <div className="rounded-2xl border border-dashed border-gray-300 bg-white px-4 py-10 text-center dark:border-gray-700 dark:bg-gray-900">
                                        <Icon name="money-bill-transfer" className="text-2xl text-gray-300 dark:text-gray-600" />
                                        <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                                            Nenhuma baixa registrada
                                        </p>
                                        <p className="mt-1 text-xs text-gray-500">
                                            {canSettle
                                                ? `Use “${settleLabel}” no topo para registrar a primeira confirmação.`
                                                : 'Este título não possui movimentações de baixa.'}
                                        </p>
                                    </div>
                                ) : (
                                    settlements.map((settlement) => {
                                        const settlementPayment = relation(settlement, 'paymentMethod');
                                        const settlementAccount = relation(settlement, 'financialAccount');
                                        const reversed = Boolean(settlement.reversal);
                                        const isReversing = reversingId === settlement.id;

                                        return (
                                            <article
                                                key={settlement.id}
                                                className={`rounded-2xl border p-4 shadow-sm ${
                                                    reversed
                                                        ? 'border-amber-200 bg-amber-50/50 dark:border-amber-900 dark:bg-amber-950/20'
                                                        : 'border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900'
                                                }`}
                                            >
                                                <div className="flex flex-wrap items-start justify-between gap-3">
                                                    <div>
                                                        <p className="text-lg font-semibold tabular-nums text-gray-950 dark:text-white">
                                                            {formatMoney(settlement.amount)}
                                                        </p>
                                                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                                                            {formatDate(settlement.settled_at)}
                                                            {settlementPayment?.name ? ` · ${settlementPayment.name}` : ''}
                                                            {settlementAccount?.name ? ` · ${settlementAccount.name}` : ''}
                                                        </p>
                                                        {settlement.notes && (
                                                            <p className="mt-1 text-sm text-gray-600 dark:text-gray-300">{settlement.notes}</p>
                                                        )}
                                                        {reversed && (
                                                            <p className="mt-2 text-xs text-amber-700 dark:text-amber-300">
                                                                Estornado em {formatDateTime(settlement.reversal.reversed_at)}
                                                                {settlement.reversal.reason ? ` — ${settlement.reversal.reason}` : ''}
                                                            </p>
                                                        )}
                                                    </div>
                                                    {!reversed && canReverse && (
                                                        <SecondaryButton
                                                            type="button"
                                                            className="!py-1.5 !text-xs"
                                                            icon="rotate-left"
                                                            onClick={() => {
                                                                setReversingId(settlement.id);
                                                                setReverseReason('');
                                                                setReverseError('');
                                                            }}
                                                        >
                                                            Estornar
                                                        </SecondaryButton>
                                                    )}
                                                </div>

                                                {isReversing && (
                                                    <div className="mt-3 rounded-xl border border-amber-200 bg-white p-3 dark:border-amber-900 dark:bg-gray-950">
                                                        <label className="text-xs font-medium text-gray-600 dark:text-gray-300" htmlFor={`reverse-reason-${settlement.id}`}>
                                                            Motivo do estorno
                                                        </label>
                                                        <textarea
                                                            id={`reverse-reason-${settlement.id}`}
                                                            value={reverseReason}
                                                            onChange={(event) => {
                                                                setReverseReason(event.target.value);
                                                                setReverseError('');
                                                            }}
                                                            rows={2}
                                                            className="mt-1 w-full rounded-lg border-gray-300 text-sm dark:border-gray-700 dark:bg-gray-900"
                                                            placeholder="Informe o motivo do estorno"
                                                        />
                                                        {reverseError && (
                                                            <p className="mt-1 text-xs text-rose-600">{reverseError}</p>
                                                        )}
                                                        <div className="mt-2 flex flex-wrap gap-2">
                                                            <PrimaryButton
                                                                type="button"
                                                                className="!bg-amber-600 hover:!bg-amber-500"
                                                                onClick={() => handleReverse(settlement)}
                                                            >
                                                                Confirmar estorno
                                                            </PrimaryButton>
                                                            <SecondaryButton
                                                                type="button"
                                                                onClick={() => {
                                                                    setReversingId(null);
                                                                    setReverseReason('');
                                                                    setReverseError('');
                                                                }}
                                                            >
                                                                Cancelar
                                                            </SecondaryButton>
                                                        </div>
                                                    </div>
                                                )}
                                            </article>
                                        );
                                    })
                                )}
                                {!isManual && settlements.length > 0 && (
                                    <p className="text-xs text-gray-500 dark:text-gray-400">{FINANCIAL_TITLE_SETTLEMENT_ORIGIN_HINT}</p>
                                )}
                            </div>
                        )}

                        {activeTab === 'cnab' && (
                            <div className="space-y-4 pt-4">
                                {currentSlip ? (
                                    <section className="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                        <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Boleto vigente</h3>
                                        <dl className="mt-4 grid gap-4 sm:grid-cols-2">
                                            <ShowDetailField label="Nosso número" value={currentSlip.our_number} />
                                            <ShowDetailField label="Status" value={currentSlip.status} />
                                            <ShowDetailField label="Linha digitável" value={currentSlip.digitable_line || '—'} />
                                            <ShowDetailField label="Conta" value={currentSlip.financial_account?.name} />
                                        </dl>
                                        <div className="mt-4 flex flex-wrap gap-2">
                                            <SecondaryButton type="button" icon="barcode" onClick={printBoleto}>
                                                Imprimir boleto
                                            </SecondaryButton>
                                            <SecondaryButton
                                                type="button"
                                                icon="file-export"
                                                onClick={() => router.visit(route('financial.boletos.index'))}
                                            >
                                                Hub de boletos
                                            </SecondaryButton>
                                        </div>
                                    </section>
                                ) : (
                                    <div className="rounded-2xl border border-dashed border-gray-300 bg-white px-4 py-10 text-center dark:border-gray-700 dark:bg-gray-900">
                                        <Icon name="barcode" className="text-2xl text-gray-300 dark:text-gray-600" />
                                        <p className="mt-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                                            Nenhum boleto gerado
                                        </p>
                                        <p className="mt-1 text-xs text-gray-500">
                                            Configure CNAB na conta bancária e use Imprimir boleto para gerar.
                                        </p>
                                    </div>
                                )}

                                {cnabOccurrences.length > 0 && (
                                    <section className="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                        <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Histórico CNAB</h3>
                                        <ul className="mt-4 space-y-3">
                                            {cnabOccurrences.map((occurrence) => (
                                                <li key={occurrence.id} className="rounded-xl border border-gray-100 px-3 py-2 text-sm dark:border-gray-800">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <span className="font-medium">{occurrence.event}</span>
                                                        <span className="text-xs text-gray-500">{formatDateTime(occurrence.processed_at)}</span>
                                                    </div>
                                                    <p className="mt-1 text-xs text-gray-500">
                                                        {occurrence.direction === 'remittance' ? 'Remessa' : 'Retorno'}
                                                        {occurrence.cnab_file?.original_name ? ` · ${occurrence.cnab_file.original_name}` : ''}
                                                    </p>
                                                </li>
                                            ))}
                                        </ul>
                                    </section>
                                )}
                            </div>
                        )}

                        {activeTab === 'historico' && (
                            <ol className="relative mt-4 space-y-0 border-l border-gray-200 pl-5 dark:border-gray-800">
                                {statusHistory.map((event, index) => {
                                    const eventTheme = RECORD_SHOW_THEMES[event.tone] ?? RECORD_SHOW_THEMES.open;

                                    return (
                                        <li key={`${event.at}-${index}`} className="relative pb-5 last:pb-0">
                                            <span className={`absolute -left-[27px] top-1 flex h-4 w-4 items-center justify-center rounded-full ring-4 ring-white dark:ring-gray-950 ${eventTheme.iconWrap}`}>
                                                <span className="h-1.5 w-1.5 rounded-full bg-white" />
                                            </span>
                                            <div className="rounded-2xl border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{event.label}</p>
                                                    <p className="text-xs text-gray-500">{formatDateTime(event.at)}</p>
                                                </div>
                                                <p className="mt-0.5 text-sm text-gray-500 dark:text-gray-400">{event.detail}</p>
                                            </div>
                                        </li>
                                    );
                                })}
                            </ol>
                        )}

                        {activeTab === 'vinculos' && (
                            <div className="grid gap-4 pt-4 lg:grid-cols-2">
                                <section className="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                                        {isReceivable ? 'Cliente' : 'Fornecedor'}
                                    </h3>
                                    {title.partner?.id ? (
                                        <div className="mt-3 space-y-2">
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    openTab({ route: 'partners.index' });
                                                    router.visit(workspacePathname(route('partners.index')), {
                                                        preserveState: true,
                                                        preserveScroll: true,
                                                        onSuccess: () => reloadListData({ search: title.partner.name }),
                                                    });
                                                }}
                                                className="text-left text-base font-semibold text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                                            >
                                                {title.partner.name}
                                            </button>
                                            <dl className="grid gap-3 sm:grid-cols-2">
                                                <ShowDetailField label="Documento" value={title.partner.document} />
                                                <ShowDetailField label="E-mail" value={title.partner.email} />
                                                <ShowDetailField label="Telefone" value={title.partner.phone} />
                                                <ShowDetailField label="WhatsApp" value={title.partner.whatsapp} />
                                            </dl>
                                        </div>
                                    ) : (
                                        <p className="mt-2 text-sm text-gray-500">Nenhum parceiro vinculado.</p>
                                    )}
                                </section>

                                <section className="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900">
                                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Documentos</h3>
                                    {commercialDocument ? (
                                        <div className="mt-3 space-y-3">
                                            <FinancialTitleRelatedLinks
                                                commercialDocument={commercialDocument}
                                                relatedDocuments={title.related_commercial_documents ?? []}
                                                onOpenCommercialDocument={onOpenCommercialDocument}
                                            />
                                            {(title.related_commercial_documents ?? []).length === 0 && (
                                                <p className="text-sm text-gray-600 dark:text-gray-300">
                                                    {commercialDocumentLinkLabel(commercialDocument, billingCycle)}
                                                </p>
                                            )}
                                        </div>
                                    ) : (
                                        <p className="mt-2 text-sm text-gray-500">Título lançado manualmente, sem documento de origem.</p>
                                    )}

                                    {fiscalDocuments.length > 0 && (
                                        <ul className="mt-4 space-y-2">
                                            {fiscalDocuments.map((doc) => (
                                                <li key={doc.id}>
                                                    <button
                                                        type="button"
                                                        className="inline-flex items-center gap-1.5 text-sm text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
                                                        onClick={() => printFiscal(doc)}
                                                    >
                                                        <Icon name="file-invoice" className="text-xs" />
                                                        Imprimir {fiscalDocumentTypeLabels[doc.type] ?? 'nota'}
                                                        {doc.number ? ` ${doc.number}` : ''}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </section>
                            </div>
                        )}

                        {activeTab === 'anexos' && (
                            <div className="pt-4">
                                <AttachmentManager
                                    attachments={title.attachments ?? []}
                                    storeRoute="financial.titles.attachments.store"
                                    storeParams={{ financialTitle: title.id }}
                                    reloadOnly={['modalProps']}
                                    modalType="show-title"
                                    emptyMessage="Nenhum anexo vinculado. Arraste um arquivo para anexar comprovantes, boletos ou contratos."
                                />
                            </div>
                        )}
                    </ModuleTabsShell>
                </div>

                <aside className="space-y-4 lg:sticky lg:top-0">
                    <ShowSideCard icon="layer-group" title="Classificação">
                        <dl className="space-y-3">
                            <ShowDetailField
                                label="Plano de contas"
                                value={chartOfAccount ? `${chartOfAccount.code} — ${chartOfAccount.name}` : '—'}
                            />
                            <ShowDetailField label="Centro de custo" value={costCenter?.name} />
                            <ShowDetailField label="Forma de pagamento" value={paymentMethod?.name} />
                        </dl>
                    </ShowSideCard>

                    <ShowSideCard icon="hashtag" title="Identificação">
                        <dl className="space-y-3">
                            <ShowDetailField
                                label="Parcela"
                                value={
                                    title.installment != null && title.installments_total != null
                                        ? `${title.installment} de ${title.installments_total}`
                                        : 'Única'
                                }
                            />
                            <ShowDetailField label="Cadastrado em" value={formatDateTime(title.created_at)} />
                        </dl>
                    </ShowSideCard>
                </aside>
            </div>
        </div>
    );
}

export { displayStatus, formatDate };
