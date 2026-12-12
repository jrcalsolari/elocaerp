import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import { fieldSpanClass } from '@/Components/Form/FormGrid';

export default function FormField({
    label,
    htmlFor,
    error,
    hint,
    required = false,
    span = 6,
    className = '',
    children,
}) {
    const hasError = Boolean(error);

    return (
        <div
            className={`${fieldSpanClass(span)} ${className}`.trim()}
            data-field-error={hasError ? 'true' : undefined}
            {...(htmlFor ? { 'data-tour-field': htmlFor } : {})}
        >
            {label && (
                <InputLabel
                    htmlFor={htmlFor}
                    className={hasError ? 'text-red-600 dark:text-red-400' : ''}
                >
                    {label}
                    {required && <span className="ml-0.5 text-indigo-500">*</span>}
                </InputLabel>
            )}
            <div className={label ? 'mt-1' : ''}>{children}</div>
            {hint && !error && (
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{hint}</p>
            )}
            <InputError className="mt-1" message={error} />
        </div>
    );
}
