import Icon from '@/Components/Icon';

function formatMonthLabel(month) {
    if (!month) {
        return '';
    }

    const [year, monthNumber] = month.split('-').map(Number);
    const label = new Date(year, monthNumber - 1, 1).toLocaleDateString('pt-BR', {
        month: 'long',
        year: 'numeric',
    });

    return label.charAt(0).toUpperCase() + label.slice(1);
}

export default function AvailabilityMonthNav({ month, onMonthChange, processing = false }) {
    const shiftMonth = (delta) => {
        const [year, monthNumber] = String(month).split('-').map(Number);
        const next = new Date(year, monthNumber - 1 + delta, 1);
        onMonthChange?.(`${next.getFullYear()}-${String(next.getMonth() + 1).padStart(2, '0')}`);
    };

    return (
        <div className="flex items-center gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 shadow-sm dark:border-gray-700 dark:bg-gray-800/80">
            <button
                type="button"
                onClick={() => shiftMonth(-1)}
                disabled={processing}
                className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 transition hover:bg-gray-100 hover:text-indigo-600 dark:hover:bg-gray-700 dark:hover:text-indigo-300"
                aria-label="Mês anterior"
            >
                <Icon name="chevron-left" className="text-xs" />
            </button>
            <span className="min-w-[8.5rem] px-2 text-center text-sm font-semibold text-gray-800 dark:text-gray-100">
                {formatMonthLabel(month)}
                {processing ? (
                    <Icon name="spinner" className="ml-1.5 animate-spin text-indigo-500" />
                ) : null}
            </span>
            <button
                type="button"
                onClick={() => shiftMonth(1)}
                disabled={processing}
                className="flex h-7 w-7 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-indigo-600 dark:hover:bg-gray-700 dark:hover:text-indigo-300"
                aria-label="Próximo mês"
            >
                <Icon name="chevron-right" className="text-xs" />
            </button>
        </div>
    );
}
