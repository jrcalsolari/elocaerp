import { formatMoney } from '@/utils/money';

/**
 * Painel lateral reutilizável para fluxos Picker → Summary.
 */
export default function ContextSummaryPanel({
    title = 'Resumo',
    primaryLabel = 'Selecione um registro',
    secondaryLabel = null,
    meta = null,
    lines = [],
    emptyLinesMessage = 'Nenhum item',
    footerRows = [],
    totalLabel = 'Total',
    totalValue = 0,
    money = true,
    children = null,
}) {
    const formatValue = (value) => (money ? formatMoney(value) : value);

    return (
        <div className="rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div className="border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">{title}</p>
                <p className="mt-0.5 truncate text-sm font-medium text-gray-800 dark:text-gray-100">{primaryLabel}</p>
                {secondaryLabel ? (
                    <p className="mt-0.5 truncate text-xs text-gray-500 dark:text-gray-400">{secondaryLabel}</p>
                ) : null}
                {meta ? (
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{meta}</p>
                ) : null}
            </div>

            {children ?? (
                <ul className="max-h-48 space-y-2 overflow-y-auto px-4 py-3">
                    {lines.length === 0 ? (
                        <li className="text-sm text-gray-400">{emptyLinesMessage}</li>
                    ) : (
                        lines.map((line, index) => (
                            <li key={`${line.name}-${index}`} className="flex items-start justify-between gap-3 text-sm">
                                <span className="min-w-0 truncate text-gray-600 dark:text-gray-300">{line.name}</span>
                                <span className="shrink-0 tabular-nums text-gray-800 dark:text-gray-100">
                                    {formatValue(line.amount ?? line.value ?? 0)}
                                </span>
                            </li>
                        ))
                    )}
                </ul>
            )}

            {footerRows.length > 0 && (
                <div className="space-y-2 border-t border-gray-100 px-4 py-3 text-sm dark:border-gray-800">
                    {footerRows.map((row) => (
                        <div key={row.label} className="flex justify-between text-gray-500 dark:text-gray-400">
                            <span>{row.label}</span>
                            <span className={`tabular-nums ${row.tone === 'warning' ? 'text-amber-700 dark:text-amber-300' : 'text-gray-800 dark:text-gray-100'}`}>
                                {formatValue(row.value)}
                            </span>
                        </div>
                    ))}
                </div>
            )}

            <div className="flex items-baseline justify-between border-t border-gray-200 px-4 py-3 dark:border-gray-700">
                <span className="text-sm font-medium text-gray-700 dark:text-gray-200">{totalLabel}</span>
                <span className="text-xl font-semibold tabular-nums text-gray-900 dark:text-white">
                    {formatValue(totalValue)}
                </span>
            </div>
        </div>
    );
}
