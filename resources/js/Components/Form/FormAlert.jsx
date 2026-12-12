const TONES = {
    danger: {
        box: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
        icon: 'circle-exclamation',
    },
    warning: {
        box: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200',
        icon: 'triangle-exclamation',
    },
    info: {
        box: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
        icon: 'circle-info',
    },
};

export default function FormAlert({ tone = 'danger', className = '', children }) {
    const visual = TONES[tone] ?? TONES.danger;

    return (
        <div className={`mb-4 flex items-start gap-3 rounded-xl border px-4 py-3 text-sm ${visual.box} ${className}`.trim()}>
            <i className={`fa-solid fa-${visual.icon} mt-0.5 shrink-0`} aria-hidden />
            <div>{children}</div>
        </div>
    );
}
