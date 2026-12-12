import { Description, Field, Label, Switch } from '@headlessui/react';

export default function ToggleSwitch({
    checked = false,
    onChange,
    label,
    description,
    disabled = false,
    name,
    className = '',
    'aria-label': ariaLabel,
}) {
    const isOn = Boolean(checked);

    return (
        <Field
            disabled={disabled}
            className={`flex items-center justify-between gap-3 ${className}`.trim()}
        >
            {(label || description) && (
                <div className="min-w-0 flex-1">
                    {label && (
                        <Label className="cursor-pointer text-sm font-medium text-gray-800 dark:text-gray-100">
                            {label}
                        </Label>
                    )}
                    {description && (
                        <Description className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {description}
                        </Description>
                    )}
                </div>
            )}
            <Switch
                checked={isOn}
                onChange={onChange}
                name={name}
                aria-label={ariaLabel}
                className={`relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 dark:focus-visible:ring-offset-gray-900 ${
                    isOn ? 'bg-indigo-600' : 'bg-gray-200 dark:bg-gray-600'
                }`}
            >
                <span
                    aria-hidden
                    className={`pointer-events-none inline-block size-4 rounded-full bg-white shadow transition ${
                        isOn ? 'translate-x-6' : 'translate-x-1'
                    }`}
                />
            </Switch>
        </Field>
    );
}
