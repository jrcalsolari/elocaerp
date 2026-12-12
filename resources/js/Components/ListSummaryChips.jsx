import { formatMoney } from '@/utils/money';

const tones = {
    red: {
        base: 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200',
        active: 'ring-2 ring-red-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-red-800 dark:text-red-100',
    },
    amber: {
        base: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        active: 'ring-2 ring-amber-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-amber-900 dark:text-amber-100',
    },
    orange: {
        base: 'border-orange-200 bg-orange-50 text-orange-800 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200',
        active: 'ring-2 ring-orange-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-orange-900 dark:text-orange-100',
    },
    sky: {
        base: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
        active: 'ring-2 ring-sky-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-sky-900 dark:text-sky-100',
    },
    blue: {
        base: 'border-blue-200 bg-blue-50 text-blue-800 dark:border-blue-900 dark:bg-blue-950/40 dark:text-blue-200',
        active: 'ring-2 ring-blue-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-blue-900 dark:text-blue-100',
    },
    indigo: {
        base: 'border-indigo-200 bg-indigo-50 text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200',
        active: 'ring-2 ring-indigo-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-indigo-900 dark:text-indigo-100',
    },
    green: {
        base: 'border-green-200 bg-green-50 text-green-800 dark:border-green-900 dark:bg-green-950/40 dark:text-green-200',
        active: 'ring-2 ring-green-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-green-900 dark:text-green-100',
    },
    rose: {
        base: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
        active: 'ring-2 ring-rose-500 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-rose-900 dark:text-rose-100',
    },
    gray: {
        base: 'border-gray-200 bg-gray-50 text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200',
        active: 'ring-2 ring-gray-400 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-gray-900 dark:text-gray-100',
    },
    slate: {
        base: 'border-slate-200 bg-slate-50 text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200',
        active: 'ring-2 ring-slate-400 ring-offset-1 dark:ring-offset-gray-950',
        value: 'text-slate-900 dark:text-slate-100',
    },
};

/**
 * Faixa compacta de status (filtro ou indicador).
 * Use em financeiro, faturamento e disponibilidade — não para totais da grade.
 */
export default function ListSummaryChips({ items = [], className = 'mb-3' }) {
    if (!items.length) {
        return null;
    }

    return (
        <div className={`flex flex-wrap items-center gap-1.5 ${className}`} data-tour="tour-summary-cards">
            {items.map((item) => {
                const tone = tones[item.tone] ?? tones.gray;
                const clickable = typeof item.onClick === 'function';
                const displayValue = item.money
                    ? formatMoney(item.value)
                    : (item.value ?? item.count);

                const className = [
                    'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-left transition',
                    tone.base,
                    clickable ? 'cursor-pointer hover:shadow-sm' : 'cursor-default',
                    item.active ? tone.active : '',
                ].join(' ');

                const content = (
                    <>
                        <span className="text-[11px] font-medium text-gray-500 dark:text-gray-400">
                            {item.label}
                        </span>
                        <span className={`text-xs font-semibold tabular-nums ${tone.value}`}>
                            {displayValue}
                        </span>
                        {item.money && item.count != null ? (
                            <span className="text-[11px] text-gray-500 dark:text-gray-400">
                                ({item.count})
                            </span>
                        ) : null}
                    </>
                );

                if (!clickable) {
                    return (
                        <div key={item.key} className={className}>
                            {content}
                        </div>
                    );
                }

                return (
                    <button key={item.key} type="button" className={className} onClick={item.onClick}>
                        {content}
                    </button>
                );
            })}
        </div>
    );
}
