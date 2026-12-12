export default function ActivationColetaDashboard({ entityDiscovery, onOpenKind }) {
    if (!entityDiscovery?.files) {
        return null;
    }

    const { files, entities } = entityDiscovery;

    const percent =
        files.total > 0 ? Math.round((files.processed / files.total) * 100) : 0;

    return (
        <div className="space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4 dark:border-gray-800 dark:bg-gray-900/40">
            <div>
                <p className="text-xs font-semibold uppercase tracking-wide text-gray-500">Arquivos em processamento</p>
                <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                    {files.processed}/{files.total} ({percent}%)
                </p>
                <div className="mt-2 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-800">
                    <div className="h-full bg-sky-600" style={{ width: `${percent}%` }} />
                </div>
            </div>

            <div className="grid grid-cols-3 gap-2 text-center text-xs">
                <motionlessKpi label="Processados" value={files.processed} />
                <motionlessKpi label="Sucesso" value={files.success} tone="emerald" />
                <motionlessKpi label="Erro" value={files.error} tone="red" />
            </div>

            <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                {(entities ?? []).map((card) => (
                    <button
                        key={card.key}
                        type="button"
                        onClick={() => onOpenKind?.(card.key)}
                        className="rounded-md border border-gray-200 bg-white px-3 py-2 text-left text-sm hover:border-indigo-300 dark:border-gray-700 dark:bg-gray-950 dark:hover:border-indigo-700"
                    >
                        <span className="font-medium text-gray-900 dark:text-gray-100">{card.label}</span>
                        <span className="mt-1 block text-xs text-gray-500">
                            {card.discovered} descoberto(s) · {card.pending_decision} pendente(s)
                        </span>
                    </button>
                ))}
            </div>
        </div>
    );
}

function motionlessKpi({ label, value, tone }) {
    const tones = {
        emerald: 'text-emerald-700 dark:text-emerald-300',
        red: 'text-red-700 dark:text-red-300',
        default: 'text-gray-900 dark:text-gray-100',
    };

    return (
        <div className="rounded-md border border-gray-200 bg-white px-2 py-2 dark:border-gray-700 dark:bg-gray-950">
            <div className={`text-lg font-semibold ${tones[tone] ?? tones.default}`}>{value}</div>
            <div className="text-gray-500">{label}</div>
        </div>
    );
}