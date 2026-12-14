import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowNotice,
    ShowSection,
    ShowSummaryList,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PurchaseFiscalSummary from '@/Pages/Operation/Purchases/Partials/PurchaseFiscalSummary';
import { fiscalDocumentStatusLabels, fiscalDocumentStatusTones, fiscalDocumentTypeLabels } from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { canDownloadFiscalXml, canPrintFiscalDanfe, downloadFiscalXml } from '@/utils/fiscalDocument';
import {
    commercialDocumentActionLabel,
    commercialDocumentOriginFieldLabel,
    openCommercialDocument,
} from '@/utils/commercialDocumentLink';
import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import OpenFiscalRejectionAiButton from '@/Components/Ai/OpenFiscalRejectionAiButton';
import { useMemo, useState } from 'react';
import FiscalDocumentEventsPanel from '@/Pages/Fiscal/Documents/Partials/FiscalDocumentEventsPanel';
import { canEmitFiscalDocument, useFiscalDocumentActions } from '@/hooks/useFiscalDocumentActions';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';

const TAX_CODE_LABELS = {
    ICMS: 'ICMS',
    ST: 'ICMS ST',
    IPI: 'IPI',
    PIS: 'PIS',
    COFINS: 'COFINS',
    II: 'II',
    ISS: 'ISS',
};

function amountOf(value) {
    const number = Number(value);

    return Number.isFinite(number) ? number : 0;
}

function noteAdjustments(fiscalDocument) {
    const totals = fiscalDocument.tax_snapshot?.icms_tot ?? {};

    return [
        { label: 'Frete', value: amountOf(totals.vFrete) },
        { label: 'Seguro', value: amountOf(totals.vSeg) },
        { label: 'Desconto', value: amountOf(totals.vDesc) },
        { label: 'Outras despesas', value: amountOf(totals.vOutro) },
    ].filter((row) => row.value > 0);
}

function FiscalDocumentItemsTable({ items = [] }) {
    return (
        <ShowTable
            rows={items}
            empty="Nenhum item no documento fiscal."
            columns={[
                {
                    key: 'description',
                    label: 'Descrição',
                    render: (item) => (
                        <>
                            <p className="font-medium text-gray-900 dark:text-gray-100">{item.description}</p>
                            {item.product_code && <p className="text-xs text-gray-500 dark:text-gray-400">{item.product_code}</p>}
                        </>
                    ),
                },
                { key: 'quantity', label: 'Qtd.', align: 'end' },
                { key: 'unit_price', label: 'Unitário', align: 'end', render: (item) => formatMoney(item.unit_price) },
                { key: 'total', label: 'Total', align: 'end', render: (item) => <span className="font-semibold">{formatMoney(item.total)}</span> },
                {
                    key: 'taxes',
                    label: 'Impostos',
                    render: (item) => (
                        <div className="flex flex-wrap gap-1">
                            {(item.taxes ?? []).map((tax) => (
                                <span
                                    key={tax.id ?? `${item.id}-${tax.tax_code}`}
                                    className="rounded-md bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium tabular-nums text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                                >
                                    {TAX_CODE_LABELS[tax.tax_code] ?? tax.tax_code} {formatMoney(tax.amount)}
                                </span>
                            ))}
                        </div>
                    ),
                },
            ]}
        />
    );
}

export default function FiscalDocumentShowPanel({ fiscalDocument, canPrintDanfe = false, fiscalReadiness, onClose }) {
    const { open: openPrintPreview } = usePrintPreview();
    const { handleCorrection, handleRetryCorrection } = useFiscalDocumentActions({ preserveScroll: true });
    const [activeTab, setActiveTab] = useState('resumo');

    if (!fiscalDocument) {
        return null;
    }

    const originDocument = fiscalDocument.commercial_document ?? fiscalDocument.commercialDocument;
    const originActionLabel = commercialDocumentActionLabel(originDocument);
    const showDanfe = canPrintDanfe || canPrintFiscalDanfe(fiscalDocument);

    const dataTabLabel = fiscalDocument.type === 'nf_purchase'
        ? 'Dados da NF'
        : `Dados ${fiscalDocumentTypeLabels[fiscalDocument.type] ?? 'NF-e'}`;

    const eventCount = fiscalDocument.events?.length ?? 0;
    const adjustments = noteAdjustments(fiscalDocument);
    const approximateTax = amountOf(fiscalDocument.tax_snapshot?.icms_tot?.vTotTrib);
    const taxIsApproximate = approximateTax > 0
        && Math.abs(approximateTax - amountOf(fiscalDocument.tax_total)) < 0.005;

    const tabs = useMemo(() => [
        { id: 'resumo', label: 'Resumo', icon: 'circle-info' },
        { id: 'nfe', label: dataTabLabel, icon: 'file-invoice' },
        { id: 'itens', label: 'Itens', icon: 'boxes-stacked', badge: fiscalDocument.items?.length ?? 0 },
        { id: 'eventos', label: 'Eventos', icon: 'file-signature', badge: eventCount > 0 ? eventCount : undefined },
    ], [dataTabLabel, eventCount, fiscalDocument.items?.length]);

    const openDanfe = () => {
        openPrintPreview(
            absoluteRoute('fiscal.documents.danfe', fiscalDocument.id),
            `DANFE — ${fiscalDocument.number ?? fiscalDocument.id}`,
        );
    };

    const statusProblem = ['rejected', 'inutilized', 'denied', 'cancelled'].includes(fiscalDocument.status) && fiscalDocument.status_message;

    return (
        <div className="space-y-5">
            {canEmitFiscalDocument(fiscalDocument) && ['nfe', 'nfce', 'nfse'].includes(fiscalDocument.type) && (
                <FiscalEmissionSetupAlert documentType={fiscalDocument.type} readiness={fiscalReadiness} />
            )}
            <RecordShowHero
                theme={themeFromStatus(fiscalDocument.status)}
                eyebrow={fiscalDocumentTypeLabels[fiscalDocument.type] ?? 'Documento fiscal'}
                eyebrowIcon="file-invoice"
                title={fiscalDocument.number || 'Documento fiscal'}
                subtitle={fiscalDocument.partner?.name}
                chips={fiscalDocument.series ? [`Série ${fiscalDocument.series}`] : []}
                badge={(
                    <StatusBadge
                        entityType="fiscal_document"
                        value={fiscalDocument.status}
                        labels={fiscalDocumentStatusLabels}
                        tones={fiscalDocumentStatusTones}
                        size="lg"
                    />
                )}
                amount={formatMoney(fiscalDocument.total)}
                amountLabel="Total da nota"
                facts={[
                    { label: 'Emissão', icon: 'calendar', value: formatDate(fiscalDocument.issue_date) },
                    { label: 'Filial', icon: 'building', value: fiscalDocument.branch?.name ?? '—' },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(fiscalDocument.items?.length ?? 0) },
                    originDocument && {
                        label: commercialDocumentOriginFieldLabel(originDocument),
                        icon: 'link',
                        value: originDocument.number ?? '—',
                    },
                ].filter(Boolean)}
                actions={[
                    { key: 'ai', element: <OpenFiscalRejectionAiButton fiscalDocument={fiscalDocument} /> },
                    showDanfe && { key: 'danfe', label: fiscalDocument.type === 'nfce' ? 'Imprimir DANFE NFC-e' : 'Imprimir DANFE', icon: 'file-pdf', variant: 'primary', onClick: openDanfe },
                    canDownloadFiscalXml(fiscalDocument) && { key: 'xml', label: 'Baixar XML', icon: 'file-code', onClick: () => downloadFiscalXml(fiscalDocument.id) },
                    originDocument && originActionLabel && {
                        key: 'origin',
                        label: originActionLabel,
                        icon: 'arrow-up-right-from-square',
                        onClick: () => openCommercialDocument(originDocument),
                    },
                ]}
            />

            <ModuleTabsShell tabs={tabs} activeTab={activeTab} onTabChange={setActiveTab}>
                {activeTab === 'resumo' && (
                    <div className="space-y-5">
                        {statusProblem && (
                            <ShowNotice
                                tone="danger"
                                title={fiscalDocument.status === 'rejected' ? 'Rejeição SEFAZ/ADN' : 'Situação fiscal'}
                            >
                                <span className="whitespace-pre-line">
                                    {fiscalDocument.status === 'rejected' && fiscalDocument.status_code ? `${fiscalDocument.status_code} — ` : ''}
                                    {fiscalDocument.status_message}
                                </span>
                            </ShowNotice>
                        )}
                        <ShowLayout
                            aside={(
                                <ShowSection title="Valores" icon="calculator">
                                    <ShowSummaryList
                                        items={[
                                            { label: 'Subtotal', value: formatMoney(fiscalDocument.subtotal) },
                                            ...adjustments.map((row) => ({ label: row.label, value: formatMoney(row.value) })),
                                            { label: taxIsApproximate ? 'Tributos aproximados' : 'Impostos', value: formatMoney(fiscalDocument.tax_total) },
                                            { label: 'Total', value: formatMoney(fiscalDocument.total), emphasize: true },
                                        ]}
                                    />
                                    {taxIsApproximate && (
                                        <p className="mt-3 text-xs text-gray-500 dark:text-gray-400">
                                            Tributos aproximados são informativos e não entram na soma do total.
                                        </p>
                                    )}
                                </ShowSection>
                            )}
                        >
                            <ShowSection title="Dados gerais" icon="circle-info">
                                <ShowFieldGrid columns={3}>
                                    <ShowDetailField label="Parceiro" icon="user" value={fiscalDocument.partner?.name} />
                                    <ShowDetailField label="Filial" icon="building" value={fiscalDocument.branch?.name} />
                                    <ShowDetailField label="Emissão" icon="calendar" value={formatDate(fiscalDocument.issue_date)} />
                                    {originDocument && (
                                        <ShowDetailField
                                            label={commercialDocumentOriginFieldLabel(originDocument)}
                                            icon="link"
                                            value={originDocument.number}
                                        />
                                    )}
                                    {fiscalDocument.protocol && (
                                        <ShowDetailField label="Protocolo" icon="stamp" value={fiscalDocument.protocol} mono />
                                    )}
                                    {fiscalDocument.access_key && (
                                        <ShowDetailField label="Chave de acesso" icon="key" value={fiscalDocument.access_key} mono span="full" />
                                    )}
                                </ShowFieldGrid>
                            </ShowSection>
                        </ShowLayout>
                    </div>
                )}

                {activeTab === 'nfe' && (
                    <PurchaseFiscalSummary
                        purchase={{
                            issue_date: fiscalDocument.issue_date,
                            metadata: {
                                nfe_access_key: fiscalDocument.access_key,
                                nfe_number: fiscalDocument.number,
                                nfe_series: fiscalDocument.series,
                                tax_summary: fiscalDocument.tax_snapshot?.icms_tot ?? {},
                                purchase_order_ref: fiscalDocument.metadata?.purchase_order_ref,
                                carrier_name: fiscalDocument.metadata?.carrier_name,
                            },
                        }}
                        fiscalDocument={fiscalDocument}
                    />
                )}

                {activeTab === 'itens' && (
                    <ShowSection title="Itens e impostos" icon="boxes-stacked" count={fiscalDocument.items?.length ?? 0} flush>
                        <FiscalDocumentItemsTable items={fiscalDocument.items ?? []} />
                    </ShowSection>
                )}

                {activeTab === 'eventos' && (
                    <ShowSection title="Eventos" icon="file-signature" description="Autorização, cancelamento e cartas de correção.">
                        <FiscalDocumentEventsPanel
                            fiscalDocument={fiscalDocument}
                            onNewCorrection={handleCorrection}
                            onRetryCorrection={handleRetryCorrection}
                        />
                    </ShowSection>
                )}
            </ModuleTabsShell>
        </div>
    );
}
