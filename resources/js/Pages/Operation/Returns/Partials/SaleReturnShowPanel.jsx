import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    financialTitleStatusLabels,
    financialTitleStatusTones,
    saleReturnTypeLabels,
} from '@/config/constants';
import SaleReturnSummaryPanel from '@/Pages/Operation/Returns/Partials/SaleReturnSummaryPanel';
import { formatDate } from '@/utils/datetime';
import { commercialDocumentHref, openCommercialDocument } from '@/utils/commercialDocumentLink';
import { formatMoney } from '@/utils/money';
import { formatProductLabel } from '@/utils/productLabel';
import { formatQty } from '@/utils/quantity';
import { useConfirm } from '@/Components/ConfirmDialog';
import { documentCancelReasonPrompt } from '@/utils/rentalCancelConfirm';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { router } from '@inertiajs/react';

const paymentTermsLabels = {
    cash: 'À vista',
    installments: 'Parcelado',
};

function DocumentLink({ document, label }) {
    const href = commercialDocumentHref(document);

    if (!href) {
        return <span className="text-sm text-gray-900 dark:text-gray-100">{label ?? '—'}</span>;
    }

    return (
        <button
            type="button"
            onClick={() => openCommercialDocument(document)}
            className="text-sm font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400 dark:hover:text-indigo-300"
        >
            {label}
        </button>
    );
}

function ItemsTable({ items, emptyLabel = 'Nenhum item.' }) {
    return (
        <ShowTable
            rows={items ?? []}
            empty={emptyLabel}
            getKey={(item) => item.id ?? `${item.product_id}-${item.quantity}`}
            columns={[
                {
                    key: 'product',
                    label: 'Produto',
                    render: (item) => <span className="font-medium">{formatProductLabel(item.product, item.description ?? '—')}</span>,
                },
                { key: 'quantity', label: 'Qtd', align: 'end', render: (item) => formatQty(item.quantity) },
                { key: 'unit_price', label: 'Preço', align: 'end', render: (item) => formatMoney(item.unit_price) },
                { key: 'discount', label: 'Desconto', align: 'end', render: (item) => formatMoney(item.discount ?? 0) },
                { key: 'total', label: 'Total', align: 'end', render: (item) => <span className="font-semibold">{formatMoney(item.total)}</span> },
            ]}
        />
    );
}

export default function SaleReturnShowPanel({
    record,
    exchangeSale = null,
    saleNfe = null,
    onClose = null,
}) {
    const confirm = useConfirm();

    if (!record) {
        return null;
    }

    const reloadReturn = () => {
        if (onClose && record?.id) {
            reloadModalProps({ _modal: 'show', _record: record.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    // QA2-COM-063 (RN-AUD-02/05): devolução com efeito se cancela com motivo; o cancelamento estorna o estoque,
    // o abatimento dos títulos da venda, o reembolso e a venda de troca.
    const handleCancel = async () => {
        const reason = await confirm({
            title: 'Cancelar devolução?',
            message: 'A entrada no estoque será estornada, o abatimento nos títulos a receber da venda será desfeito e o reembolso (e a venda de troca, se houver) será cancelado.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
            prompt: documentCancelReasonPrompt,
        });

        if (!reason) {
            return;
        }

        router.post(route('commercial.documents.cancel', record.id), { reason }, {
            preserveScroll: true,
            onSuccess: reloadReturn,
        });
    };

    const canCancel = !['cancelled', 'draft'].includes(record.status);

    const metadata = record.metadata ?? {};
    const isExchange = Boolean(metadata.is_exchange);
    const customer = record.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    )?.partner;

    const returnLines = (record.items ?? []).map((item) => ({
        name: item.product?.name ?? item.description ?? '—',
        amount: Number(item.total ?? 0),
    }));

    const exchangeLines = (exchangeSale?.items ?? []).map((item) => ({
        name: item.product?.name ?? item.description ?? '—',
        amount: Number(item.total ?? 0),
    }));

    const refundAmount = Number(metadata.refund_amount ?? 0);
    const financialTitles = record.financial_titles ?? record.financialTitles ?? [];
    const abatements = metadata.receivable_abatements ?? [];
    const abatementTotal = Number(metadata.receivable_abatement_total ?? 0);
    const cancellationReason = metadata.cancellation?.reason ?? null;

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(record.status)}
                eyebrow={saleReturnTypeLabels[isExchange ? 'exchange' : 'return']}
                eyebrowIcon="rotate-left"
                title={record.number || 'Devolução'}
                subtitle={customer?.name ?? 'Cliente não informado'}
                badge={(
                    <StatusBadge
                        entityType="sale"
                        value={record.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                        size="lg"
                    />
                )}
                amount={formatMoney(record.total)}
                amountLabel="Total devolvido"
                facts={[
                    { label: 'Devolvido em', icon: 'calendar', value: formatDate(record.issue_date) },
                    { label: 'Depósito', icon: 'warehouse', value: record.warehouse?.name ?? '—' },
                    {
                        label: 'Venda de origem',
                        icon: 'cart-shopping',
                        value: (
                            <DocumentLink
                                document={record.parent ? { ...record.parent, type: 'sale' } : null}
                                label={record.parent?.number ?? '—'}
                            />
                        ),
                    },
                    isExchange && {
                        label: 'Pedido da troca',
                        icon: 'right-left',
                        value: exchangeSale
                            ? <DocumentLink document={{ ...exchangeSale, type: 'sale' }} label={exchangeSale.number ?? '—'} />
                            : '—',
                    },
                ].filter(Boolean)}
                actions={canCancel
                    ? [{ key: 'cancel', label: 'Cancelar devolução', icon: 'ban', variant: 'danger', onClick: handleCancel }]
                    : []}
            />

            {cancellationReason ? (
                <div role="note" className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-100">
                    Devolução cancelada: {cancellationReason}
                </div>
            ) : null}

            {saleNfe && record.status !== 'cancelled' ? (
                <div role="note" className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">
                    A venda {record.parent?.number} tem a NF-e {saleNfe.number ?? ''} autorizada
                    {saleNfe.access_key ? ` (chave ${saleNfe.access_key})` : ''}. A mercadoria devolvida precisa da NF-e de devolução
                    (entrada, finalidade 4, referenciando essa chave), emitida pela empresa ou recebida do cliente. O sistema ainda não
                    emite a NF-e de devolução: emita-a no emissor fiscal e registre a chave nas observações.
                </div>
            ) : null}

            <ShowLayout
                aside={(
                    <SaleReturnSummaryPanel
                        sale={{
                            number: record.parent?.number,
                            customer: customer ? { name: customer.name } : null,
                        }}
                        isExchange={isExchange}
                        returnLines={returnLines}
                        exchangeLines={exchangeLines}
                        returnTotal={Number(record.total ?? 0)}
                        exchangeTotal={Number(metadata.exchange_total ?? exchangeSale?.total ?? 0)}
                        refundAmount={refundAmount}
                        abatement={abatementTotal}
                        refundable={refundAmount}
                    />
                )}
            >
                <ShowSection title="Produtos devolvidos" icon="box-open" count={record.items?.length ?? 0} flush>
                    <ItemsTable items={record.items} emptyLabel="Nenhum produto devolvido." />
                </ShowSection>

                {isExchange ? (
                    <ShowSection title="Produtos da troca" icon="right-left" count={exchangeSale?.items?.length ?? 0} flush>
                        <ItemsTable items={exchangeSale?.items} emptyLabel="Nenhum produto na troca." />
                    </ShowSection>
                ) : null}

                {abatements.length > 0 ? (
                    <ShowSection title="Abatimento no a receber da venda" icon="file-invoice-dollar" count={abatements.length} flush>
                        <ShowTable
                            rows={abatements}
                            getKey={(row) => row.title_id}
                            columns={[
                                { key: 'description', label: 'Título', render: (row) => row.description ?? '—' },
                                { key: 'due_date', label: 'Vencimento', render: (row) => formatDate(row.due_date) },
                                { key: 'amount', label: 'Abatido', align: 'end', render: (row) => <span className="font-semibold">{formatMoney(row.amount)}</span> },
                            ]}
                        />
                    </ShowSection>
                ) : null}

                {refundAmount > 0 || financialTitles.length > 0 ? (
                    <ShowSection title="Estorno de pagamento" icon="money-bill-transfer">
                        <ShowFieldGrid columns={3}>
                            <ShowDetailField
                                label="Condição"
                                value={paymentTermsLabels[metadata.payment_terms] ?? metadata.payment_terms}
                            />
                            <ShowDetailField label="Forma de pagamento" value={metadata.payment_method} />
                            <ShowDetailField
                                label="Valor estornado"
                                value={<span className="font-semibold tabular-nums text-amber-700 dark:text-amber-300">{formatMoney(refundAmount)}</span>}
                            />
                        </ShowFieldGrid>

                        {financialTitles.length > 0 ? (
                            <div className="mt-4 overflow-hidden rounded-xl border border-gray-100 dark:border-gray-800">
                                <ShowTable
                                    rows={financialTitles}
                                    columns={[
                                        { key: 'description', label: 'Descrição' },
                                        { key: 'due_date', label: 'Vencimento', render: (title) => formatDate(title.due_date) },
                                        {
                                            key: 'status',
                                            label: 'Situação',
                                            render: (title) => (
                                                <StatusBadge
                                                    entityType="financial_title"
                                                    value={title.status}
                                                    labels={financialTitleStatusLabels}
                                                    tones={financialTitleStatusTones}
                                                />
                                            ),
                                        },
                                        { key: 'amount', label: 'Valor', align: 'end', render: (title) => <span className="font-semibold">{formatMoney(title.amount)}</span> },
                                    ]}
                                />
                            </div>
                        ) : null}
                    </ShowSection>
                ) : null}

                {record.notes ? (
                    <ShowSection title="Observações" icon="note-sticky">
                        <p className="whitespace-pre-wrap text-sm leading-relaxed text-gray-700 dark:text-gray-200">{record.notes}</p>
                    </ShowSection>
                ) : null}
            </ShowLayout>
        </div>
    );
}
