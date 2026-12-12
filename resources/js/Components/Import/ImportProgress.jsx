/**
 * Barra de progresso; sem `value`, fica indeterminada (animada).
 */
export default function ImportProgress({ value = null, max = 100, label = null, tone = 'indigo' }) {
    const percent = value === null || !max ? null : Math.max(0, Math.min(100, Math.round((value / max) * 100)));
    const bar = tone === 'emerald' ? 'bg-emerald-500' : 'bg-indigo-500';

    return (
        <div>
            <div
                className="relative h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent ?? undefined}
            >
                {percent === null ? (
                    <div className={`absolute inset-y-0 w-1/3 animate-[import-indeterminate_1.4s_ease-in-out_infinite] rounded-full ${bar}`} />
                ) : (
                    <div className={`h-full rounded-full ${bar} transition-[width] duration-500 ease-out`} style={{ width: `${percent}%` }} />
                )}
            </div>
            {label || percent !== null ? (
                <div className="mt-2 flex justify-between text-xs text-gray-500 dark:text-gray-400">
                    <span>{label}</span>
                    {percent !== null ? <span className="tabular-nums">{percent}%</span> : null}
                </div>
            ) : null}
            <style>{'@keyframes import-indeterminate{0%{left:-35%}100%{left:100%}}'}</style>
        </div>
    );
}
