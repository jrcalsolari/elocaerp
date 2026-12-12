import { formatMoney } from '@/utils/money';

const formatValue = (value, money) => (money ? formatMoney(value) : value);

export default function ActivationMetricGrid({ catalog = {}, metrics = [] }) {
    const visible = metrics.filter((metric) => catalog[metric.key] !== false && catalog[metric.key] !== null);

    if (!visible.length) {
        return null;
    }

    return (
        <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
            {visible.map((metric) => (
                <div
                    key={metric.key}
                    className="rounded-lg border border-gray-100 bg-white px-3 py-2 dark:border-gray-800 dark:bg-gray-900/40"
                >
                    <p className="text-[11px] font-medium uppercase tracking-wide text-gray-500">{metric.label}</p>
                    <p className="mt-1 text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                        {formatValue(metric.value, metric.money)}
                    </p>
                    {metric.hint && <p className="mt-0.5 text-xs text-gray-500">{metric.hint}</p>}
                </div>
            ))}
        </div>
    );
}