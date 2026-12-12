import { formatMoney } from '@/utils/money';

export const PAYMENT_LABELS = {
    '01': 'Dinheiro',
    '03': 'Cartão crédito',
    '04': 'Cartão débito',
    '17': 'PIX',
    99: 'Outros',
};

export function TopList({ rows = [], labelKey, valueKey, title }) {
    return (
        <div className="rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/50 dark:border-slate-800 dark:bg-slate-900/80 dark:shadow-none">
            {title && <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">{title}</p>}
            <ul className="max-h-64 space-y-1 overflow-y-auto text-sm">
                {rows.length === 0 && <li className="text-gray-500">Sem dados no lote.</li>}
                {rows.map((row, index) => (
                    <li key={`${row.key ?? row.document ?? row[labelKey] ?? 'row'}-${index}`} className="flex justify-between gap-2">
                        <span className="truncate">{row[labelKey] ?? row.key ?? row.label}</span>
                        <span className="shrink-0 tabular-nums text-gray-600 dark:text-gray-300">
                            {formatMoney(row[valueKey] ?? row.total)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}