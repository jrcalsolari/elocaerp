import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';

const tones = {
    red: {
        base: 'border-red-200 bg-red-50 dark:border-red-900 dark:bg-red-950/40',
        hover: 'hover:shadow-sm hover:border-red-300',
        value: 'text-red-700 dark:text-red-200',
    },
    amber: {
        base: 'border-amber-200 bg-amber-50 dark:border-amber-900 dark:bg-amber-950/40',
        hover: 'hover:shadow-sm hover:border-amber-300',
        value: 'text-amber-800 dark:text-amber-200',
    },
    sky: {
        base: 'border-sky-200 bg-sky-50 dark:border-sky-900 dark:bg-sky-950/40',
        hover: 'hover:shadow-sm hover:border-sky-300',
        value: 'text-sky-800 dark:text-sky-200',
    },
    green: {
        base: 'border-green-200 bg-green-50 dark:border-green-900 dark:bg-green-950/40',
        hover: 'hover:shadow-sm hover:border-green-300',
        value: 'text-green-800 dark:text-green-200',
    },
    indigo: {
        base: 'border-indigo-200 bg-indigo-50 dark:border-indigo-900 dark:bg-indigo-950/40',
        hover: 'hover:shadow-sm hover:border-indigo-300',
        value: 'text-indigo-800 dark:text-indigo-200',
    },
    rose: {
        base: 'border-rose-200 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/40',
        hover: 'hover:shadow-sm hover:border-rose-300',
        value: 'text-rose-800 dark:text-rose-200',
    },
    gray: {
        base: 'border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900',
        hover: 'hover:shadow-sm hover:border-gray-300',
        value: 'text-gray-900 dark:text-gray-100',
    },
};

function formatValue(widget) {
    if (widget.format === 'money') {
        return formatMoney(widget.value ?? 0);
    }

    return Number(widget.value ?? 0).toLocaleString('pt-BR');
}

export default function CockpitMetricCard({ widget, onClick }) {
    const tone = tones[widget.tone] ?? tones.gray;
    const clickable = Boolean(widget.drilldownScope && onClick);

    const className = [
        'rounded-xl border p-4 text-left transition',
        tone.base,
        clickable ? `cursor-pointer ${tone.hover}` : 'cursor-default',
    ].join(' ');

    const content = (
        <>
            <p className="text-xs font-medium text-gray-500 dark:text-gray-400">
                {widget.label}
            </p>
            <p className={`mt-1 text-lg font-semibold tabular-nums ${tone.value}`}>
                {formatValue(widget)}
            </p>
            {widget.count != null && (
                <p className="whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                    {pluralizePt(widget.count, 'registro')}
                </p>
            )}
        </>
    );

    if (!clickable) {
        return <div className={className}>{content}</div>;
    }

    return (
        <button type="button" className={className} onClick={(event) => onClick(widget, event)}>
            {content}
        </button>
    );
}
