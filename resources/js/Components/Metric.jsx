import { formatMoney } from '@/utils/money';

const numberFormat = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });

export function Metric({ label, value, suffix = '', format = 'number', hint, loading = false }) {
    let display = '—';

    if (loading) {
        display = '…';
    } else if (typeof value === 'string' && value.trim() !== '' && Number.isNaN(Number(value))) {
        // Já veio formatado (ex.: formatMoney) — não reparsear para não virar "—".
        display = value;
    } else if (value != null && !Number.isNaN(Number(value))) {
        display = format === 'currency'
            ? formatMoney(value)
            : `${numberFormat.format(Number(value))}${suffix}`;
    }

    return (
        <div className="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">{label}</p>
            <p className={`mt-2 text-2xl font-semibold tabular-nums text-gray-900 dark:text-gray-100 ${loading ? 'animate-pulse text-gray-400' : ''}`}>
                {display}
            </p>
            {hint ? <p className="mt-1 text-xs text-gray-400">{hint}</p> : null}
        </div>
    );
}

export default Metric;
