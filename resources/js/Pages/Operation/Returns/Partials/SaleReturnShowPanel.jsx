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
    onClose = null,
}) {
    if (!record) {
        return null;
    }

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
            />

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
