export default function TenantProvisionCell({ row }) {
    const status = row?.provision_status ?? 'ready';
    const progress = Math.min(100, Math.max(0, Number(row?.provision_progress) || 0));
    const label = row?.provision_step_label || row?.provision_status_label || '';
    const error = row?.provision_error;

    if (status === 'failed') {
        return (
            <div className="min-w-[9rem]">
                <p className="text-sm font-medium text-red-600 dark:text-red-400">Falhou</p>
                {error ? (
                    <p className="mt-0.5 line-clamp-2 text-[11px] text-red-500 dark:text-red-400" title={error}>
                        {error}
                    </p>
                ) : null}
            </div>
        );
    }

    if (status === 'ready') {
        return (
            <span className="text-sm text-emerald-700 dark:text-emerald-400">Pronta</span>
        );
    }

    return (
        <div className="min-w-[9.5rem]">
            <div className="flex items-baseline justify-between gap-2">
                <span className="text-sm font-medium tabular-nums text-gray-900 dark:text-gray-100">
                    {progress}%
                </span>
                <span className="truncate text-[11px] text-gray-500 dark:text-gray-400">
                    {status === 'pending' ? 'Na fila' : 'Criando'}
                </span>
            </div>
            <div
                className="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-300/90 dark:bg-gray-600"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={progress}
                aria-label={`Criação da empresa ${progress} por cento`}
                title={label}
            >
                <div
                    className="h-full rounded-full bg-indigo-500 transition-all"
                    style={{ width: `${progress}%` }}
                />
            </div>
            {label ? (
                <p className="mt-0.5 truncate text-[11px] text-gray-500 dark:text-gray-400" title={label}>
                    {label}
                </p>
            ) : null}
        </div>
    );
}
