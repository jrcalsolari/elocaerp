import { MONTH_OPTIONS } from '@/utils/monthOptions';

export default function ReportQuickDateFilters({
    filterKind = 'none',
    dateFrom = '',
    dateTo = '',
    birthMonth = '',
    onDateFromChange,
    onDateToChange,
    onBirthMonthChange,
    disabled = false,
}) {
    if (filterKind === 'birth_month') {
        return (
            <label className="flex shrink-0 items-center gap-2 text-sm text-slate-700 dark:text-slate-200">
                <span className="whitespace-nowrap font-medium">Mês</span>
                <select
                    className="rounded-md border-gray-300 py-1.5 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                    value={birthMonth || ''}
                    disabled={disabled}
                    onChange={(e) => onBirthMonthChange?.(e.target.value)}
                    aria-label="Mês de aniversário"
                >
                    {MONTH_OPTIONS.map((opt) => (
                        <option key={opt.value} value={opt.value}>
                            {opt.label}
                        </option>
                    ))}
                </select>
            </label>
        );
    }

    if (filterKind === 'period') {
        return (
            <div className="flex shrink-0 flex-wrap items-center gap-2 text-sm">
                <label className="flex items-center gap-1.5 text-slate-700 dark:text-slate-200">
                    <span className="whitespace-nowrap font-medium">De</span>
                    <input
                        type="date"
                        className="rounded-md border-gray-300 py-1.5 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                        value={dateFrom || ''}
                        disabled={disabled}
                        onChange={(e) => onDateFromChange?.(e.target.value)}
                        aria-label="Data inicial"
                    />
                </label>
                <label className="flex items-center gap-1.5 text-slate-700 dark:text-slate-200">
                    <span className="whitespace-nowrap font-medium">Até</span>
                    <input
                        type="date"
                        className="rounded-md border-gray-300 py-1.5 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-800 dark:text-gray-100"
                        value={dateTo || ''}
                        disabled={disabled}
                        onChange={(e) => onDateToChange?.(e.target.value)}
                        aria-label="Data final"
                    />
                </label>
            </div>
        );
    }

    return null;
}
