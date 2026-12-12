const ALIGN_OPTIONS = [
    { value: 'left', icon: 'align-left', label: 'Alinhar à esquerda' },
    { value: 'center', icon: 'align-center', label: 'Centralizar' },
    { value: 'right', icon: 'align-right', label: 'Alinhar à direita' },
    { value: 'justify', icon: 'align-justify', label: 'Justificar' },
];

export default function AlignButtons({
    value = 'left',
    onChange,
    disabled = false,
    includeJustify = true,
    className = 'mt-1',
}) {
    const options = includeJustify
        ? ALIGN_OPTIONS
        : ALIGN_OPTIONS.filter((option) => option.value !== 'justify');

    return (
        <div className={`flex gap-0.5 ${className}`} role="group" aria-label="Alinhamento">
            {options.map((option) => {
                const active = value === option.value;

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
