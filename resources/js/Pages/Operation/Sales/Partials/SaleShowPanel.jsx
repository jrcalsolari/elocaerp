import StatusTransitionMenu from '@/Components/Status/StatusTransitionMenu';
import StatusBadge from '@/Components/StatusBadge';
import FiscalDocumentOriginSection from '@/Components/Fiscal/FiscalDocumentOriginSection';
import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import {
    RecordShowHero,
    ShowEmpty,
    ShowLayout,
    ShowNotice,
    ShowSection,
    ShowSummaryList,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    commercialDocumentTypeLabels,
} from '@/config/constants';
import { useConfirm } from '@/Components/ConfirmDialog';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { formatMoney } from '@/utils/money';
import { formatDate } from '@/utils/datetime';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { fiscalSetupBlockingMessage } from '@/utils/fiscalEmissionSetup';
import { router, usePage } from '@inertiajs/react';
import { openSaleReturnCreate } from '@/Pages/Operation/Returns/openSaleReturnCreate';
import { useMemo } from 'react';

function resolvePrimaryNfe(sale, billing) {
    if (billing?.primary_fiscal?.id) {
        return billing.primary_fiscal;
    }

    const fromSale = (sale.fiscal_documents ?? []).find((doc) => doc.type === 'nfe');

    return fromSale ?? null;
}

export default function SaleShowPanel({
    sale,
    transitions = [],
    hasFinancialPosting = false,
    canCancel = false,
    billing = null,
    onClose,
}) {
    const confirm = useConfirm();
    const { open: openPrintPreview } = usePrintPreview();
    const pageFiscalReadiness = usePage().props.fiscalEmissionReadiness;
    // QA2-COM-056: aviso e trava pela filial da venda (billing.fiscal_readiness), não pela filial principal.
    const fiscalReadiness = billing && 'fiscal_readiness' in billing ? billing.fiscal_readiness : pageFiscalReadiness;

    if (!sale) {
        return null;
    }

    const customerParty = sale.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    );

    const reloadSale = () => {
        if (onClose && sale?.id) {
            reloadModalProps({ _modal: 'show-sale', _record: sale.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    const primaryFiscal = useMemo(() => resolvePrimaryNfe(sale, billing), [sale, billing]);
    const nfeAuthorized = primaryFiscal?.status === 'authorized';
    // QA2-COM-077: venda do PDV tem NFC-e (emitida no caixa), não NF-e; sem NFC-e autorizada não há pré-nota a oferecer.
    const isNfce = primaryFiscal?.type === 'nfce';
    const fiscalLabel = isNfce ? 'NFC-e' : 'NF-e';
    const showNfeActions = sale.status !== 'cancelled' && (!sale.pdv_session_id || nfeAuthorized);

    const openNfeDanfe = () => {
        openPrintPreview(
            absoluteRoute('operation.sales.nfe.danfe', sale.id),
            nfeAuthorized ? `${isNfce ? 'DANFE NFC-e' : 'DANFE'} — ${sale.number || sale.id}` : `Pré-NF-e — ${sale.number || sale.id}`,
        );
    };

    const downloadNfeXml = () => {
        const link = document.createElement('a');
        link.href = absoluteRoute('operation.sales.nfe.download', sale.id);
        link.rel = 'noopener';
        document.body.appendChild(link);
        link.click();
        link.remove();
    };

    const visibleTransitions = useMemo(
        () => transitions.filter((transition) => {
            if (transition.value === 'cancelled') {
                return false;
            }

            // Faturar já aprova e, com a NF-e autorizada, finaliza a venda.
            if (billing?.can_bill && (transition.value === 'approved' || transition.value === 'completed')) {
                return false;
            }

            return true;
        }),
        [billing?.can_bill, transitions],
    );

    const resendNfe = billing?.bill_action === 'resend';
    const refiscalize = billing?.bill_action === 'refiscalize';
    const billLabel = resendNfe ? 'Reenviar NF-e' : refiscalize ? 'Faturar novamente' : 'Faturar venda';
    const canGenerateReturn = Boolean(billing?.can_generate_return);
    const canReopenForEdit = Boolean(billing?.can_reopen_for_edit);

    const handleReopenForEdit = async () => {
        const accepted = await confirm({
            title: 'Reabrir pedido para edição?',
            message: [
                'O pedido voltará para rascunho para você ajustar itens e valores.',
                'Títulos em aberto sem baixa serão cancelados enquanto a NF-e não estiver autorizada.',
            ].join('\n'),
            confirmLabel: 'Reabrir',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.sales.reopen', sale.id), {}, {
            preserveScroll: true,
            onSuccess: reloadSale,
        });
    };

    const handleBill = async () => {
        const setupBlock = fiscalSetupBlockingMessage(fiscalReadiness, 'nfe');

        if (setupBlock) {
            await confirm({
                title: 'Configuração fiscal incompleta',
                message: `${setupBlock}\n\nUse o botão abaixo ou Configurações → O que usamos aqui para enviar o certificado antes de faturar.`,
                confirmLabel: 'Entendi',
                cancelLabel: 'Fechar',
                variant: 'primary',
            });

            return;
        }

        const accepted = await confirm({
            title: resendNfe ? 'Reenviar NF-e?' : refiscalize ? 'Faturar novamente?' : 'Faturar venda?',
            message: resendNfe
                ? [
                    `Cliente: ${customerParty?.partner?.name ?? '—'}`,
                    `Total: ${formatMoney(sale.total)}`,
                    '',
                    'A NF-e rejeitada será reenviada. Os títulos já lançados permanecem.',
                ].join('\n')
                : refiscalize
                  ? [
                      `Cliente: ${customerParty?.partner?.name ?? '—'}`,
                      `Total: ${formatMoney(sale.total)}`,
                      '',
                      'Será emitida uma nova NF-e e relançado o financeiro.',
                  ].join('\n')
                  : [
                    `Cliente: ${customerParty?.partner?.name ?? '—'}`,
                    `Total: ${formatMoney(sale.total)}`,
                    '',
                    'A venda será aprovada (se necessário), os títulos a receber serão gerados e a NF-e será transmitida à SEFAZ.',
                ].join('\n'),
            confirmLabel: billLabel,
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('operation.sales.bill', sale.id), {}, {
            preserveScroll: true,
            onSuccess: reloadSale,
            onError: () => reloadSale(),
        });
    };

    const handleTransition = (status) => {
        router.post(route('operation.sales.transition', sale.id), { status }, {
            preserveScroll: true,
            onSuccess: reloadSale,
        });
    };

    const handleCancel = async () => {
        // QA2-COM-055 (RN-AUD-05): o diálogo pede o motivo; o confirm devolve o texto digitado.
        const reason = await confirm({
            title: 'Cancelar venda?',
            message: 'A venda será marcada como cancelada e permanecerá no histórico.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
            prompt: documentCancelReasonPrompt,
        });

        if (!reason) {
            return;
        }

        router.post(route('commercial.documents.cancel', sale.id), { reason }, {
            preserveScroll: true,
            onSuccess: reloadSale,
        });
    };

    const items = sale.items ?? [];
    const titles = sale.financial_titles ?? [];
    const quantityFormat = { minimumFractionDigits: 0, maximumFractionDigits: 4 };
    const formatQuantity = (value) => Number(value ?? 0).toLocaleString('pt-BR', quantityFormat);
    const hasReservation = items.some((item) => Number(item.reserved_quantity ?? 0) > 0 || Number(item.shortage_quantity ?? 0) > 0);

    const actions = [
        billing?.can_bill && { key: 'bill', label: billLabel, icon: 'file-invoice-dollar', variant: 'primary', onClick: handleBill },
        showNfeActions && {
            key: 'danfe',
            label: nfeAuthorized ? (isNfce ? 'DANFE NFC-e' : 'DANFE autorizada') : 'Pré-NF-e',
            icon: 'file-pdf',
            onClick: openNfeDanfe,
            section: 'Documentos',
        },
        canGenerateReturn && { key: 'return', label: 'Gerar devolução', icon: 'rotate-left', onClick: () => openSaleReturnCreate(sale.id) },
        canReopenForEdit && { key: 'reopen', label: 'Reabrir para editar', icon: 'pen-to-square', onClick: handleReopenForEdit },
        showNfeActions && {
            key: 'xml',
            label: nfeAuthorized ? 'XML autorizado' : 'Baixar XML',
            icon: 'file-code',
            onClick: downloadNfeXml,
            menu: true,
            section: 'Documentos',
        },
        ...visibleTransitions.map((transition) => ({
            key: `transition-${transition.value}`,
            label: transition.label,
            icon: 'arrow-right-arrow-left',
            onClick: () => handleTransition(transition.value),
            menu: true,
            section: 'Mudar situação',
        })),
        canCancel && { key: 'cancel', label: 'Cancelar venda', icon: 'ban', variant: 'danger', onClick: handleCancel },
    ];

    // QA2-FIN-005 (RN-FIN-01): título cancelado fica na lista, com a situação, mas fora do total lançado.
    const activeTitles = titles.filter((title) => title.status !== 'cancelled');
    const titlesTotal = activeTitles.reduce((sum, title) => sum + Number(title.amount ?? 0), 0);

    return (
        <div className="space-y-5">
            {billing?.can_bill && <FiscalEmissionSetupAlert documentType="nfe" readiness={fiscalReadiness} />}
            <RecordShowHero
                theme={themeFromStatus(sale.status)}
                eyebrow={commercialDocumentTypeLabels[sale.type] ?? 'Venda'}
                eyebrowIcon="cart-shopping"
                title={sale.number || 'Venda'}
                subtitle={customerParty?.partner?.name}
                badge={(
                    <StatusTransitionMenu
                        entityType="sale"
                        recordId={sale.id}
                        onChanged={reloadSale}
                        fallback={<StatusBadge
                        entityType="sale"
                        value={sale.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                        size="lg"
                    />}
                    />
                )}
                amount={formatMoney(sale.total)}
                amountLabel="Total da venda"
                amountHint={hasFinancialPosting ? 'Financeiro lançado' : 'Financeiro pendente'}
                amountHintClassName={hasFinancialPosting ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}
                facts={[
                    { label: 'Emissão', icon: 'calendar', value: formatDate(sale.issue_date) },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(items.length) },
                    { label: 'Títulos', icon: 'wallet', value: activeTitles.length ? String(activeTitles.length) : 'Nenhum' },
                    {
                        label: fiscalLabel,
                        icon: 'file-invoice',
                        value: primaryFiscal
                            ? (primaryFiscal.number
                                ? `Nº ${primaryFiscal.number}${nfeAuthorized ? ' autorizada' : ''}`
                                : 'Gerada')
                            : 'Não emitida',
                    },
                ]}
                actions={actions}
            />

            {billing?.reason && !billing?.can_bill && sale.status !== 'cancelled' && (
                <ShowNotice tone="warning">{billing.reason}</ShowNotice>
            )}

            <ShowLayout
                aside={(
                    <ShowSection
                        title="Financeiro"
                        icon="wallet"
                        description={hasFinancialPosting ? 'Títulos a receber gerados por esta venda.' : 'Os títulos são gerados ao faturar.'}
                    >
                        {titles.length > 0 ? (
                            <div className="space-y-3">
                                <ul className="space-y-2">
                                    {titles.map((title) => (
                                        <li
                                            key={title.id}
                                            className="flex items-center justify-between gap-3 rounded-xl bg-gray-50 px-3 py-2 text-sm dark:bg-gray-800/50"
                                        >
                                            <span className="min-w-0 truncate text-gray-700 dark:text-gray-300">{title.description}</span>
                                            <span className="flex shrink-0 items-center gap-2">
                                                <StatusBadge entityType="financial_title" value={title.status} />
                                                <span className={`font-semibold tabular-nums ${title.status === 'cancelled' ? 'text-gray-400 line-through' : 'text-gray-900 dark:text-gray-100'}`}>
                                                    {formatMoney(title.amount)}
                                                </span>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                                <ShowSummaryList items={[{ label: 'Total lançado', value: formatMoney(titlesTotal), emphasize: true }]} />
                            </div>
                        ) : (
                            <ShowEmpty icon="wallet" title="Nenhum título lançado" />
                        )}
                    </ShowSection>
                )}
            >
                <ShowSection title="Itens" icon="boxes-stacked" count={items.length} flush>
                    <ShowTable
                        rows={items}
                        empty="Nenhum item nesta venda."
                        columns={[
                            { key: 'product', label: 'Produto', render: (item) => <span className="font-medium">{item.product?.name ?? item.description ?? '—'}</span> },
                            { key: 'quantity', label: 'Qtd.', align: 'end', render: (item) => formatQuantity(item.quantity) },
                            ...(hasReservation
                                ? [
                                    { key: 'reserved', label: 'Reservado', align: 'end', render: (item) => formatQuantity(item.reserved_quantity) },
                                    {
                                        key: 'shortage',
                                        label: 'Faltante',
                                        align: 'end',
                                        render: (item) => (
                                            <span className={Number(item.shortage_quantity ?? 0) > 0 ? 'font-semibold text-amber-600 dark:text-amber-400' : undefined}>
                                                {formatQuantity(item.shortage_quantity)}
                                            </span>
                                        ),
                                    },
                                ]
                                : []),
                            ...(items.some((item) => item.total != null)
                                ? [{ key: 'total', label: 'Total', align: 'end', render: (item) => formatMoney(item.total) }]
                                : []),
                        ]}
                    />
                </ShowSection>

                <FiscalDocumentOriginSection
                    fiscalDocument={primaryFiscal}
                    title={`${fiscalLabel} da venda`}
                    onReload={reloadSale}
                    saleContext
                />
            </ShowLayout>
        </div>
    );
}
