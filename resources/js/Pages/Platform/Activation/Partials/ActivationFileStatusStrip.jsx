import Icon from '@/Components/Icon';

const TILE_TONES = {
    gray: {
        icon: 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300',
        value: 'text-gray-900 dark:text-gray-100',
    },
    sky: {
        icon: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300',
        value: 'text-sky-700 dark:text-sky-200',
    },
    green: {
        icon: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
        value: 'text-emerald-700 dark:text-emerald-200',
    },
    red: {
        icon: 'bg-rose-100 text-rose-600 dark:bg-rose-950 dark:text-rose-300',
        value: 'text-rose-700 dark:text-rose-200',
    },
};

/**
 * Faixa única de status da coleta (substitui alerta + dashboard de arquivos).
 */
export default function ActivationFileStatusStrip({ filesByState = {}, totalCount = 0, processingQueue = 0 }) {
    const processing =
        (filesByState.received ?? 0) +
        (filesByState.interpreted ?? 0) +
        (filesByState.validated ?? 0);
    const success = (filesByState.staged ?? 0) + (filesByState.effected ?? 0);
    const error = filesByState.error ?? 0;
    const skipped = filesByState.skipped ?? 0;
    const total = totalCount > 0 ? totalCount : processing + success + error + skipped;
    const processingValue = processing + (processingQueue > 0 ? processingQueue : 0);
    const isProcessing = processing + processingQueue > 0;

    const tiles = [
        { key: 'total', label: 'No lote', value: total, icon: 'layer-group', tone: 'gray' },
        {
            key: 'processing',
            label: 'Processando',
            value: processingValue,
            icon: isProcessing ? 'spinner' : 'hourglass-half',
            spin: isProcessing,
            tone: isProcessing ? 'sky' : 'gray',
        },
        { key: 'success', label: 'Sucesso', value: success, icon: 'circle-check', tone: 'green' },
        { key: 'error', label: 'Erro', value: error, icon: 'triangle-exclamation', tone: error > 0 ? 'red' : 'gray' },
    ];

    const segments = total > 0
        ? [
              { key: 'success', value: success, className: 'bg-emerald-500' },
              { key: 'processing', value: processing, className: 'bg-sky-400 animate-pulse' },
              { key: 'error', value: error, className: 'bg-rose-500' },
              { key: 'skipped', value: skipped, className: 'bg-gray-300 dark:bg-gray-600' },
          ].filter((segment) => segment.value > 0)
        : [];

    const successPercent = total > 0 ? Math.round((success / total) * 100) : 0;

    return (
        <div className="rounded-2xl border border-gray-200/80 bg-white p-3 shadow-sm dark:border-gray-800 dark:bg-gray-900/60">
            <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {tiles.map((tile) => {
                    const tone = TILE_TONES[tile.tone] ?? TILE_TONES.gray;

                    return (
                        <div
                            key={tile.key}
                            className="flex items-center gap-3 rounded-xl bg-gray-50/80 px-3 py-2.5 dark:bg-gray-800/40"
                        >
                            <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-lg ${tone.icon}`}>
                                <Icon name={tile.icon} className={`text-sm ${tile.spin ? 'animate-spin' : ''}`} />
                            </span>
                            <div className="min-w-0">
                                <p className={`text-lg font-semibold leading-tight tabular-nums ${tone.value}`}>
                                    {Number(tile.value ?? 0).toLocaleString('pt-BR')}
                                </p>
                                <p className="truncate text-[11px] font-medium text-gray-500 dark:text-gray-400">{tile.label}</p>
                            </div>
                        </div>
                    );
                })}
            </div>

            {segments.length > 0 && (
                <div className="mt-3 flex items-center gap-3">
                    <div
                        className="flex h-1.5 flex-1 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800"
                        role="img"
                        aria-label={`${successPercent}% das notas processadas com sucesso`}
                    >
                        {segments.map((segment) => (
                            <div
                                key={segment.key}
                                className={`h-full transition-all duration-500 ${segment.className}`}
                                style={{ width: `${(segment.value / total) * 100}%` }}
                            />
                        ))}
                    </div>
                    <span className="shrink-0 text-[11px] font-semibold tabular-nums text-gray-500 dark:text-gray-400">
                        {successPercent}% ok
                    </span>
                </div>
            )}
        </div>
    );
}
