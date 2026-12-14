import StatusTransitionMenu from '@/Components/Status/StatusTransitionMenu';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowSummaryList,
    themeFromStatus,
} from '@/Components/RecordShow';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PurchaseFiscalSummary, { PurchaseInstallmentsTable } from '@/Pages/Operation/Purchases/Partials/PurchaseFiscalSummary';
import PurchaseItemsTable, { mergePurchaseShowItems } from '@/Pages/Operation/Purchases/Partials/PurchaseItemsTable';
import { buildHighlightTaxLines } from '@/config/fiscalTaxLabels';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    commercialDocumentTypeLabels,
} from '@/config/constants';
import { useConfirm } from '@/Components/ConfirmDialog';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import FiscalDocumentOriginSection from '@/Components/Fiscal/FiscalDocumentOriginSection';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { reloadListData, reloadModalProps } from '@/hooks/useWorkspaceModal';
import { reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';
import { formatDate } from '@/utils/datetime';

export default function PurchaseShowPanel({
    purchase,
    fiscalDocument = null,
    transitions = [],
    hasFinancialPosting = false,
    canCancel = false,
    canDelete = false,
    onClose,
}) {
    const confirm = useConfirm();
    const { open: openPrintPreview } = usePrintPreview();
    const [activeTab, setActiveTab] = useState('resumo');

    const supplierParty = purchase?.parties?.find((party) => party.role === 'supplier');
    const metadata = purchase?.metadata ?? {};
    const payments = metadata.payments ?? [];
    const financialTitles = purchase?.financial_titles ?? purchase?.financialTitles ?? [];
    const taxSummary = metadata.tax_summary ?? fiscalDocument?.tax_snapshot?.icms_tot ?? {};
    const taxHighlights = buildHighlightTaxLines(taxSummary).filter((line) => line.key !== 'vNF');

    const showItems = useMemo(
        () => mergePurchaseShowItems(purchase?.items ?? [], fiscalDocument?.items ?? []),
        [purchase?.items, fiscalDocument?.items],
    );

    const tabs = useMemo(() => {
        const next = [
            { id: 'resumo', label: 'Resumo', icon: 'circle-info' },
            { id: 'itens', label: 'Itens', icon: 'boxes-stacked', badge: purchase?.items?.length ?? 0 },
        ];

        if (fiscalDocument || metadata.nfe_access_key) {
            next.push({ id: 'nfe', label: 'NF-e', icon: 'file-invoice' });
        }

        if (payments.length > 0 || financialTitles.length > 0) {
            next.push({
                id: 'pagamento',
                label: hasFinancialPosting ? 'Financeiro' : 'Parcelas',
                icon: 'wallet',
                badge: financialTitles.length || payments.length,
            });
        }

        return next;
    }, [purchase?.items?.length, fiscalDocument, metadata.nfe_access_key, payments.length, financialTitles.length, hasFinancialPosting]);

    if (!purchase) {
        return null;
    }

    const reloadPurchase = () => {
        if (onClose && purchase?.id) {
            reloadModalProps({ _modal: 'show-purchase', _record: purchase.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    const handleCancel = async () => {
        // QA2-COM-055 (RN-AUD-05): o diálogo pede o motivo; o confirm devolve o texto digitado.
        const reason = await confirm({
            title: 'Cancelar compra?',
            message: 'A compra será marcada como cancelada. Estoque e títulos em aberto serão estornados quando aplicável.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
            prompt: documentCancelReasonPrompt,
        });

        if (!reason) {
            return;
        }

        router.post(route('commercial.documents.cancel', purchase.id), { reason }, {
            preserveScroll: true,
            onSuccess: reloadPurchase,
        });
    };

    const handleTransition = (status) => {
        if (status === 'cancelled') {
            handleCancel();

            return;
        }

        router.post(route('operation.purchases.transition', purchase.id), { status }, {
            preserveScroll: true,
            onSuccess: reloadPurchase,
        });
    };

    const handleDelete = async () => {
        const accepted = await confirm({
            title: 'Excluir compra?',
            message: 'Esta ação não pode ser desfeita. A compra e o documento fiscal vinculado serão removidos.',
            confirmLabel: 'Excluir',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('operation.purchases.destroy', purchase.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (onClose) {
                    onClose();
                }
            },
        });
    };

    const openPayables = () => {
        router.visit(workspacePathname(route('financial.titles.payable')), {
            preserveState: true,
            preserveScroll: true,
            onSuccess: () => reloadListData({ commercial_document_id: purchase.id }),
        });
    };

    const actions = [
        {
            key: 'print',
            label: 'Imprimir compra',
            icon: 'print',
            onClick: () => openPrintPreview(
                absoluteRoute('commercial.documents.print', purchase.id),
                `Compra — ${purchase.number ?? 'documento'}`,
            ),
        },
        financialTitles.length > 0 && { key: 'payables', label: 'Ver no financeiro', icon: 'wallet', onClick: openPayables },
        ...transitions.map((transition) => ({
            key: `transition-${transition.value}`,
            label: transition.label,
            icon: 'arrow-right-arrow-left',
            variant: transitions.length === 1 ? 'primary' : undefined,
            menu: transitions.length > 1,
            section: 'Mudar situação',
            onClick: () => handleTransition(transition.value),
        })),
        canCancel && { key: 'cancel', label: 'Cancelar compra', icon: 'ban', variant: 'danger', onClick: handleCancel },
        canDelete && { key: 'delete', label: 'Excluir compra', icon: 'trash', variant: 'danger', onClick: handleDelete },
    ];

    const total = taxSummary.vNF ?? purchase.total;

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(purchase.status)}
                eyebrow={commercialDocumentTypeLabels[purchase.type] ?? 'Compra'}
                eyebrowIcon="cart-flatbed"
                title={purchase.number || 'Compra'}
                subtitle={supplierParty?.partner?.name ?? 'Sem fornecedor'}
                badge={(
                    <StatusTransitionMenu
                        entityType="purchase"
                        recordId={purchase.id}
                        onChanged={reloadPurchase}
                        fallback={<StatusBadge
                        entityType="purchase"
                        value={purchase.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                        size="lg"
                    />}
                    />
                )}
                amount={formatMoney(total)}
                amountLabel="Total da compra"
                amountHint={hasFinancialPosting ? 'Financeiro lançado' : 'Financeiro pendente'}
                amountHintClassName={hasFinancialPosting ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400'}
                facts={[
                    { label: 'Emissão', icon: 'calendar', value: formatDate(purchase.issue_date) },
                    { label: 'Depósito', icon: 'warehouse', value: purchase.warehouse?.name ?? '—' },
                    { label: 'Filial', icon: 'building', value: purchase.branch?.name ?? '—' },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(purchase.items?.length ?? 0) },
                ]}
                actions={actions}
            />

            <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'resumo' && (
                    <ShowLayout
                        aside={(
                            <ShowSection
                                title="Valores"
                                icon="calculator"
                                description={(fiscalDocument || metadata.nfe_access_key) ? 'Impostos detalhados na aba NF-e.' : null}
                            >
                                <ShowSummaryList
                                    items={[
                                        { label: 'Subtotal produtos', value: formatMoney(purchase.subtotal) },
                                        Number(purchase.freight_amount) > 0 && { label: 'Frete', value: formatMoney(purchase.freight_amount) },
                                        Number(purchase.discount) > 0 && { label: 'Desconto', value: formatMoney(purchase.discount) },
                                        ...taxHighlights.map((line) => ({ label: line.label, value: formatMoney(line.value) })),
                                        { label: 'Total da compra', value: formatMoney(total), emphasize: true },
                                    ]}
                                />
                            </ShowSection>
                        )}
                    >
                        <ShowSection title="Dados gerais" icon="circle-info">
                            <ShowFieldGrid columns={3}>
                                <ShowDetailField label="Fornecedor" icon="truck-field" value={supplierParty?.partner?.name} />
                                <ShowDetailField label="Emissão" icon="calendar" value={formatDate(purchase.issue_date)} />
                                <ShowDetailField label="Depósito" icon="warehouse" value={purchase.warehouse?.name} />
                                <ShowDetailField label="Filial" icon="building" value={purchase.branch?.name} />
                                <ShowDetailField label="Financeiro" icon="wallet" value={hasFinancialPosting ? 'Lançado' : 'Pendente'} />
                                {metadata.import_source && (
                                    <ShowDetailField
                                        label="Origem"
                                        icon="file-import"
                                        value={<span className="capitalize">{metadata.import_source.replace(/_/g, ' ')}</span>}
                                    />
                                )}
                            </ShowFieldGrid>
                        </ShowSection>

                        <FiscalDocumentOriginSection
                            fiscalDocument={fiscalDocument}
                            title="NF-e da compra"
                            onReload={reloadPurchase}
                        />
                    </ShowLayout>
                )}

                {activeTab === 'itens' && (
                    <ShowSection title="Itens da compra" icon="boxes-stacked" count={purchase.items?.length ?? 0}>
                        <PurchaseItemsTable
                            items={showItems}
                            fiscalItems={fiscalDocument?.items ?? []}
                            readOnly
                        />
                    </ShowSection>
                )}

                {activeTab === 'nfe' && (
                    <ShowSection title="NF-e" icon="file-invoice">
                        <PurchaseFiscalSummary purchase={purchase} fiscalDocument={fiscalDocument} hidePayments embedded />
                    </ShowSection>
                )}

                {activeTab === 'pagamento' && (
                    <ShowSection title={hasFinancialPosting ? 'Contas a pagar' : 'Parcelas previstas'} icon="wallet">
                        <PurchaseInstallmentsTable payments={payments} financialTitles={financialTitles} />
                    </ShowSection>
                )}
            </ModuleTabsShell>
        </div>
    );
}
