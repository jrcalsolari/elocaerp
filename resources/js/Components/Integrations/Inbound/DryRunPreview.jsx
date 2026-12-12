import Icon from '@/Components/Icon';
import { previewValue } from '@/utils/inboundMapping';

const STATUS = {
    succeeded: { icon: 'circle-check', tone: 'emerald', label: (action) => (action === 'update' ? 'Seria atualizado' : 'Seria criado') },
    locked: { icon: 'lock', tone: 'amber', label: () => 'Bloqueado pela situação' },
    filtered: { icon: 'filter-circle-xmark', tone: 'gray', label: () => 'Ignorado' },
    failed: { icon: 'circle-exclamation', tone: 'rose', label: () => 'Não passaria' },
};

const TONES = {
    emerald: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/30 dark:text-emerald-200',
    amber: 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200',
    gray: 'border-gray-200 bg-gray-50 text-gray-700 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300',
    rose: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-200',
};

/**
 * Resultado da simulação (dry-run): o que cada ação do evento faria, com os dados mapeados e os erros.
 */
export default function DryRunPreview({ result, onJumpToMapping }) {
    if (!result) {
        return null;
    }

    const actions = result.actions?.length ? result.actions : [{ key: 'principal', name: 'Destino principal', status: result.status, message: result.message, errors: result.errors, preview: result.preview }];
    const overall = STATUS[result.status] ?? STATUS.failed;

    return (
        <div className="space-y-4">
            <div className={`flex items-start gap-3 rounded-2xl border px-4 py-3 ${TONES[overall.tone]}`}>
                <Icon name={overall.icon} className="mt-0.5 text-lg" />
                <div className="min-w-0 flex-1">
                    <p className="text-sm font-semibold">
                        {result.status === 'succeeded' ? `${actions.filter((action) => action.status === 'succeeded').length} de ${actions.length} ações gravariam` : overall.label(result.preview?.action)}
                    </p>
                    <p className="mt-0.5 text-xs opacity-90">{result.message}</p>
                    {result.status === 'failed' && actions.length > 1 && (
                        <p className="mt-1 text-xs font-medium">Como o evento é atômico, nenhuma ação seria gravada.</p>
                    )}
                </div>
                <span className="shrink-0 text-[11px] opacity-70">Nada foi gravado</span>
            </div>

            {result.mapping_issues?.length > 0 && (
                <ul className="space-y-1 rounded-xl border border-amber-200 bg-amber-50/70 px-4 py-2.5 text-xs text-amber-800 dark:border-amber-900 dark:bg-amber-950/30 dark:text-amber-200">
                    {result.mapping_issues.map((issue, index) => (
                        <li key={index} className="flex items-start gap-1.5">
                            <Icon name={issue.level === 'info' ? 'circle-info' : 'triangle-exclamation'} className="mt-0.5" />
                            {issue.message}
                        </li>
                    ))}
                </ul>
            )}

            <ol className="space-y-3">
                {actions.map((action, index) => (
                    <ActionResult key={`${action.key}-${index}`} index={index} action={action} multiple={actions.length > 1} onJumpToMapping={onJumpToMapping} />
                ))}
            </ol>
        </div>
    );
}

function ActionResult({ index, action, multiple, onJumpToMapping }) {
    const preview = action.preview ?? {};
    const meta = STATUS[action.status] ?? STATUS.failed;
    const data = preview.data ?? {};
    const scalarEntries = Object.entries(data).filter(([, value]) => !Array.isArray(value) && (value === null || typeof value !== 'object'));
    const listEntries = Object.entries(data).filter(([, value]) => Array.isArray(value) && value.length > 0 && typeof value[0] === 'object');
    const errors = Object.entries(action.errors ?? {});

    return (
        <li className="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-950">
            <header className="flex flex-wrap items-center gap-2 border-b border-gray-100 px-4 py-2.5 dark:border-gray-800">
                {multiple && <span className="flex h-6 w-6 items-center justify-center rounded-lg bg-violet-100 text-xs font-bold text-violet-700 dark:bg-violet-950 dark:text-violet-200">{index + 1}</span>}
                <span className="text-sm font-semibold text-gray-900 dark:text-white">{action.name}</span>
                {preview.target_label && <span className="text-xs text-gray-500">→ {preview.target_label}</span>}
                <span className={`ml-auto inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[11px] font-medium ${TONES[meta.tone]}`}>
                    <Icon name={meta.icon} />
                    {meta.label(preview.action)}
                </span>
            </header>

            <div className="space-y-3 px-4 py-3">
                {(action.status !== 'succeeded' || action.rolled_back) && <p className="text-xs text-gray-600 dark:text-gray-300">{action.message}</p>}

                {(preview.external_id || preview.existing) && (
                    <p className="flex flex-wrap items-center gap-2 text-xs text-gray-500">
                        {preview.external_id && (
                            <span>ID externo <code className="rounded bg-gray-100 px-1 font-mono dark:bg-gray-800">{preview.external_id}</code></span>
                        )}
                        {preview.existing && (
                            <span className="inline-flex items-center gap-1 text-indigo-700 dark:text-indigo-300">
                                <Icon name="link" />
                                vinculado a {preview.existing.label}
                            </span>
                        )}
                    </p>
                )}

                {errors.length > 0 && (
                    <ul className="space-y-1">
                        {errors.map(([field, messages]) => (
                            <li key={field} className="flex items-start gap-2 rounded-lg bg-rose-50 px-3 py-1.5 text-xs text-rose-800 dark:bg-rose-950/30 dark:text-rose-200">
                                <code className="shrink-0 font-mono font-semibold">{field}</code>
                                <span className="min-w-0 flex-1">{[].concat(messages).join(' ')}</span>
                                {onJumpToMapping && (
                                    <button type="button" onClick={() => onJumpToMapping(action.key, field)} className="shrink-0 font-medium underline-offset-2 hover:underline">
                                        Ajustar
                                    </button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}

                {scalarEntries.length > 0 && (
                    <dl className="grid gap-x-6 gap-y-1.5 text-xs sm:grid-cols-2">
                        {scalarEntries.map(([key, value]) => (
                            <div key={key} className="flex min-w-0 items-baseline gap-2">
                                <dt className="shrink-0 font-mono text-gray-400">{key}</dt>
                                <dd className={`truncate ${typeof value === 'string' && value.startsWith('«') ? 'italic text-violet-600 dark:text-violet-300' : 'text-gray-800 dark:text-gray-100'}`} title={previewValue(value)}>
                                    {typeof value === 'string' && value.startsWith('«') ? `registro de ${value.slice(1, -1)}` : previewValue(value)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}

                {listEntries.map(([key, rows]) => {
                    const columns = [...new Set(rows.flatMap((row) => Object.keys(row)))].slice(0, 8);

                    return (
                        <div key={key} className="overflow-x-auto rounded-xl border border-gray-100 dark:border-gray-800">
                            <p className="border-b border-gray-100 bg-gray-50 px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:bg-gray-900">
                                {key} · {rows.length} {rows.length === 1 ? 'linha' : 'linhas'}
                            </p>
                            <table className="min-w-full text-xs">
                                <thead>
                                    <tr>
                                        {columns.map((column) => (
                                            <th key={column} className="px-3 py-1.5 text-left font-mono font-medium text-gray-400">{column}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                                    {rows.slice(0, 20).map((row, rowIndex) => (
                                        <tr key={rowIndex}>
                                            {columns.map((column) => (
                                                <td key={column} className="max-w-[12rem] truncate px-3 py-1.5 text-gray-700 dark:text-gray-200">{previewValue(row[column])}</td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    );
                })}
            </div>
        </li>
    );
}
