import { saleReturnTypeLabels } from '@/config/constants';
import { formatMoney } from '@/utils/money';

export default function SaleReturnSummaryPanel({
    sale = null,
    isExchange = false,
    returnLines = [],
    exchangeLines = [],
    returnTotal = 0,
    exchangeTotal = 0,
    refundAmount = 0,
    abatement = 0,
    refundable = null,
}) {
    const difference = Math.round((returnTotal - exchangeTotal) * 100) / 100;

    return (
        <div className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Resumo</p>
                <p className="mt-0.5 truncate text-sm font-medium text-gray-800 dark:text-gray-100">
                    {sale?.customer?.name ?? 'Selecione a venda'}
                </p>
                {sale?.number ? (
                    <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">
                        Venda {sale.number}
                    </p>
                ) : null}
                {sale ? (
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {saleReturnTypeLabels[isExchange ? 'exchange' : 'return']}
                    </p>
                ) : null}
            </div>

            <ul className="max-h-48 space-y-2 overflow-y-auto px-4 py-3">
                {returnLines.length === 0 ? (
                    <li className="text-sm text-gray-400">Nenhum item devolvido</li>
                ) : (
                    returnLines.map((line, index) => (
                        <li key={`return-${line.name}-${index}`} className="flex items-start justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate text-gray-600 dark:text-gray-300">{line.name}</span>
                            <span className="shrink-0 tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(line.amount)}</span>
                        </li>
                    ))
                )}
            </ul>

            {isExchange && exchangeLines.length > 0 && (
                <ul className="max-h-36 space-y-2 overflow-y-auto border-t border-gray-100 px-4 py-3 dark:border-gray-800">
                    <li className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Troca</li>
                    {exchangeLines.map((line, index) => (
                        <li key={`exchange-${line.name}-${index}`} className="flex items-start justify-between gap-3 text-sm">
                            <span className="min-w-0 truncate text-gray-600 dark:text-gray-300">{line.name}</span>
                            <span className="shrink-0 tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(line.amount)}</span>
                        </li>
                    ))}
                </ul>
            )}

            <div className="space-y-2 border-t border-gray-100 px-4 py-3 text-sm dark:border-gray-800">
                <div className="flex justify-between text-gray-500 dark:text-gray-400">
                    <span>Devolução</span>
                    <span className="tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(returnTotal)}</span>
                </div>
                {isExchange && (
                    <div className="flex justify-between text-gray-500 dark:text-gray-400">
                        <span>Troca</span>
                        <span className="tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(exchangeTotal)}</span>
                    </div>
                )}
                {abatement > 0 && (
                    <div className="flex justify-between text-gray-500 dark:text-gray-400">
                        <span>Abatido no a receber</span>
                        <span className="tabular-nums text-gray-800 dark:text-gray-100">{formatMoney(abatement)}</span>
                    </div>
                )}
                {(refundable ?? difference) > 0 && (
                    <div className="flex justify-between text-gray-500 dark:text-gray-400">
                        <span>Estorno</span>
                        <span className="tabular-nums text-amber-700 dark:text-amber-300">{formatMoney(refundAmount || (refundable ?? difference))}</span>
                    </div>
                )}
            </div>

            <div className="flex items-baseline justify-between border-t border-gray-200 px-4 py-3 dark:border-gray-700">
                <span className="text-sm font-medium text-gray-700 dark:text-gray-200">
                    {isExchange ? 'Saldo' : 'Total'}
                </span>
                <span className="text-xl font-semibold tabular-nums text-gray-900 dark:text-white">
                    {formatMoney(isExchange ? Math.abs(difference) : returnTotal)}
                </span>
            </div>
        </div>
    );
}
