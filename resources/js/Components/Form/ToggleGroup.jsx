import ToggleSwitch from '@/Components/Form/ToggleSwitch';

export default function ToggleGroup({ title, description, children }) {
    return (
        <div className="rounded-xl border border-indigo-100 bg-gradient-to-br from-indigo-50/60 to-white p-4 dark:border-indigo-900/60 dark:from-indigo-950/30 dark:to-gray-900">
            {title && (
                <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100">{title}</h3>
            )}
            {description && (
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{description}</p>
            )}
            <div className={`${title || description ? 'mt-3' : ''} grid gap-3 sm:grid-cols-2`}>{children}</div>
        </div>
    );
}

export function ToggleOption({ label, description, checked, onChange, disabled = false }) {
    const isOn = Boolean(checked);

    return (
        <div
            className={`rounded-xl border p-3 transition ${
                isOn
                    ? 'border-indigo-300 bg-white shadow-sm dark:border-indigo-700 dark:bg-indigo-950/40'
                    : 'border-gray-200 bg-white/70 dark:border-gray-700 dark:bg-gray-900/60'
            }`}
        >
            <ToggleSwitch
                checked={isOn}
                onChange={onChange}
                label={label}
                description={description}
                disabled={disabled}
            />
        </div>
    );
}
