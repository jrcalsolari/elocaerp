import FiscalTaxDisplay from '@/Components/Fiscal/FiscalTaxDisplay';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';

export function PurchaseInstallmentsTable({ payments = [], financialTitles = [] }) {
    const rows = financialTitles.length > 0
        ? financialTitles.map((title) => ({
            key: title.id,
            due_date: title.due_date,
            amount: title.amount,
            status: title.status,
            installment: title.installment,
            installments_total: title.installments_total,
        }))
        : payments.map((payment, index) => ({
            key: payment.installment_number ?? index,
            due_date: payment.due_date,
            amount: payment.amount,
            status: 'pending',
            installment: payment.installment_number ?? index + 1,
            installments_total: payments.length,
        }));

    if (rows.length === 0) {
        return null;
    }

    return (
        <div className="overflow-x-auto">
            <table className="min-w-full text-sm">
                <thead>
                    <tr className="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700">
                        <th className="py-2 pr-3">Parcela</th>
                        <th className="py-2 pr-3">Vencimento</th>
                        <th className="py-2 pr-3 text-right">Valor</th>
                        {financialTitles.length > 0 && <th className="py-2">Situação</th>}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row.key} className="border-b border-gray-100 dark:border-gray-800">
                            <td className="py-2 pr-3 tabular-nums">
                                {row.installment}
                                {row.installments_total > 1 ? `/${row.installments_total}` : ''}
                            </td>
                            <td className="py-2 pr-3">{formatDate(row.due_date)}</td>
                            <td className="py-2 pr-3 text-right tabular-nums">{formatMoney(row.amount)}</td>
                            {financialTitles.length > 0 && (
                                <td className="py-2 capitalize">{row.status ?? '—'}</td>
                            )}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function PurchaseFiscalSummary({
    purchase,
    fiscalDocument,
    compact = false,
    hidePayments = false,
    showZeroTaxValues = false,
    embedded = false,
}) {
    const metadata = purchase?.metadata ?? {};
    const taxSummary = metadata.tax_summary ?? fiscalDocument?.tax_snapshot?.icms_tot ?? {};
    const payments = metadata.payments ?? [];
    const fiscalItems = fiscalDocument?.items ?? [];
    const hasNfe = Boolean(fiscalDocument || metadata.nfe_access_key);
    const hasTaxData = Object.keys(taxSummary).length > 0 || fiscalItems.length > 0;

    if (!hasNfe && !hasTaxData) {
        return null;
    }

    const cardClass = embedded
        ? 'space-y-5'
        : 'space-y-5 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900';

    return (
        <div className={embedded && !compact ? cardClass : 'space-y-4'}>
            {hasNfe && (
                <div className={embedded ? '' : cardClass}>
                    {!compact && (
                        <h3 className="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">
                            {fiscalDocument?.type === 'nf_purchase' ? 'Identificação da NF' : 'Identificação da NF-e'}
                        </h3>
                    )}
                    <dl className="grid gap-3 sm:grid-cols-2 text-sm">
                        <div>
                            <dt className="text-xs uppercase tracking-wide text-gray-500">Número / Série</dt>
                            <dd className="mt-0.5 font-medium">
                                {metadata.nfe_number ?? fiscalDocument?.number ?? '—'}
                                {' / '}
                                {metadata.nfe_series ?? fiscalDocument?.series ?? '—'}
                            </dd>
                        </div>
                        <div>
                            <dt className="text-xs uppercase tracking-wide text-gray-500">Emissão</dt>
                            <dd className="mt-0.5">{formatDate(fiscalDocument?.issue_date ?? purchase?.issue_date)}</dd>
                        </div>
                        {(metadata.purchase_order_ref || fiscalDocument?.metadata?.purchase_order_ref) && (
                            <div>
                                <dt className="text-xs uppercase tracking-wide text-gray-500">Pedido fornecedor</dt>
                                <dd className="mt-0.5">
                                    {metadata.purchase_order_ref ?? fiscalDocument?.metadata?.purchase_order_ref}
                                </dd>
                            </div>
                        )}
                        {metadata.carrier_name && (
                            <div>
                                <dt className="text-xs uppercase tracking-wide text-gray-500">Transportadora</dt>
                                <dd className="mt-0.5">{metadata.carrier_name}</dd>
                            </div>
                        )}
                        <div className="sm:col-span-2">
                            <dt className="text-xs uppercase tracking-wide text-gray-500">Chave de acesso</dt>
                            <dd className="mt-0.5 break-all font-mono text-xs text-gray-700 dark:text-gray-300">
                                {metadata.nfe_access_key ?? fiscalDocument?.access_key ?? '—'}
                            </dd>
                        </div>
                    </dl>
                </div>
            )}

            {hasTaxData && (
                <FiscalTaxDisplay
                    taxSummary={taxSummary}
                    items={fiscalItems}
                    compact={compact}
                    embedded
                    showZeroValues={showZeroTaxValues}
                />
            )}

            {payments.length > 0 && !hidePayments && (
                <div className={embedded ? '' : cardClass}>
                    {!compact && (
                        <h3 className="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">Parcelas</h3>
                    )}
                    <PurchaseInstallmentsTable payments={payments} />
                </div>
            )}
        </div>
    );
}
