const VERTICAL_ALIGN_OPTIONS = [
    { value: 'top', icon: 'arrow-up-to-line', label: 'Alinhar ao topo' },
    { value: 'middle', icon: 'arrows-up-down', label: 'Alinhar ao centro' },
    { value: 'bottom', icon: 'arrow-down-to-line', label: 'Alinhar à base' },
];

export function normalizeVerticalAlign(value, fallback = 'top') {
    const raw = String(value ?? '').toLowerCase().trim();
    if (raw === 'center' || raw === 'middle') {
        return 'middle';
    }
    if (raw === 'bottom') {
        return 'bottom';
    }
    if (raw === 'top' || raw === 'baseline' || raw === 'text-top') {
        return 'top';
    }

    return fallback;
}

export default function VerticalAlignButtons({
    value = 'top',
    onChange,
    disabled = false,
    className = 'mt-1',
}) {
    const current = normalizeVerticalAlign(value);

    return (
        <div className={`flex gap-0.5 ${className}`} role="group" aria-label="Alinhamento vertical">
            {VERTICAL_ALIGN_OPTIONS.map((option) => {
                const active = current === option.value;

                return (
                    <button
                        key={option.value}
                        type="button"
                        disabled={disabled}
                        title={option.label}
                        aria-label={option.label}
                        aria-pressed={active}
                        className={`rounded px-2 py-1 text-sm disabled:opacity-40 ${
                            active
                                ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300'
                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800'
                        }`}
                        onClick={() => onChange?.(option.value)}
                    >
                        <i className={`fa-solid fa-${option.icon}`} aria-hidden />
                    </button>
                );
            })}
        </div>
    );
}
