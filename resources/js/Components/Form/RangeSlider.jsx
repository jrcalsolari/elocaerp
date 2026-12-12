import { useId } from 'react';

/**
 * Slider acessível (input range nativo) com o preenchimento do trilho na cor do tema.
 */
export default function RangeSlider({
    value,
    min = 0,
    max = 100,
    step = 1,
    onChange,
    label,
    disabled = false,
    className = '',
    valueLabel = null,
}) {
    const id = useId();
    const numeric = Number(value);
    const percent = max > min ? Math.min(100, Math.max(0, ((numeric - min) / (max - min)) * 100)) : 0;

    return (
        <div className={className}>
            {label && (
                <div className="mb-1 flex items-center justify-between gap-2 text-xs">
                    <label htmlFor={id} className="font-medium text-gray-600 dark:text-gray-300">{label}</label>
                    {valueLabel !== null && (
                        <span className="tabular-nums font-semibold text-indigo-700 dark:text-indigo-300">{valueLabel}</span>
                    )}
                </div>
            )}
            <input
                id={id}
                type="range"
                min={min}
                max={max}
                step={step}
                value={Number.isFinite(numeric) ? numeric : min}
                disabled={disabled}
                onChange={(event) => onChange?.(Number(event.target.value))}
                aria-valuetext={valueLabel ?? undefined}
                className="h-1.5 w-full cursor-pointer appearance-none rounded-full accent-violet-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500/40 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-gray-700"
                style={{ background: `linear-gradient(to right, rgb(99 102 241) 0%, rgb(124 58 237) ${percent}%, rgb(156 163 175 / 0.35) ${percent}%)` }}
            />
        </div>
    );
}
