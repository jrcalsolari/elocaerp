import FileDropzone from '@/Components/FileDropzone';
import Icon from '@/Components/Icon';
import ImportProgress from '@/Components/Import/ImportProgress';
import { openExport } from '@/utils/openExport';

export const IMPORT_ACCEPT = '.xlsx,.csv,.txt,.json,application/json,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

const FORMATS = [
    { icon: 'file-excel', color: 'text-green-600', label: 'Excel', detail: '.xlsx, várias abas' },
    { icon: 'file-csv', color: 'text-emerald-600', label: 'CSV', detail: 'vírgula, ponto e vírgula ou tab' },
    { icon: 'file-code', color: 'text-sky-600', label: 'JSON', detail: 'lista de objetos, aninhados também' },
];

export function formatBytes(bytes) {
    if (!bytes) {
        return '';
    }

    const units = ['B', 'KB', 'MB', 'GB'];
    const exponent = Math.min(units.length - 1, Math.floor(Math.log(bytes) / Math.log(1024)));

    return `${(bytes / 1024 ** exponent).toLocaleString('pt-BR', { maximumFractionDigits: 1 })} ${units[exponent]}`;
}

/**
 * Etapa 1: escolher o arquivo. Ele sobe direto ao bucket temporário e é lido na fila; aqui só mostramos o
 * andamento. Depois da leitura, permite escolher a aba e a linha do cabeçalho.
 */
export default function ImportStepFile({ config, state }) {
    const { run, uploading, uploadProgress, progress, start } = state;
    const analyzing = run?.phase === 'analyzing';
    const failed = run?.phase === 'failed' && !run?.headers?.length;

    if (uploading || analyzing) {
        return (
            <div className="mx-auto flex max-w-xl flex-col items-center py-16 text-center">
                <div className="mb-6 flex h-16 w-16 items-center justify-center rounded-2xl bg-indigo-50 text-2xl text-indigo-600 dark:bg-indigo-500/10">
                    <Icon name={uploading ? 'cloud-arrow-up' : 'magnifying-glass-chart'} className={uploading ? 'animate-bounce' : 'animate-pulse'} />
                </div>
                <h3 className="text-lg font-semibold text-gray-900 dark:text-gray-100">
                    {uploading ? 'Enviando arquivo…' : 'Lendo o arquivo…'}
                </h3>
                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    {uploading
                        ? 'O arquivo vai direto para um armazenamento temporário seguro.'
                        : run?.message || 'Identificando abas, colunas e linhas. Você pode deixar esta janela aberta.'}
                </p>
                <div className="mt-6 w-full">
                    <ImportProgress
                        value={uploading ? uploadProgress : null}
                        max={100}
                        label={uploading ? `${uploadProgress}%` : progress.total ? `${progress.processed.toLocaleString('pt-BR')} linhas` : null}
                    />
                </div>
            </div>
        );
    }

    return (
        <div className="mx-auto max-w-3xl py-6">
            <div className="mb-6">
                <h3 className="text-xl font-semibold text-gray-900 dark:text-gray-100">Escolha o arquivo com {config.label.toLowerCase()}</h3>
                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Na próxima etapa você liga cada coluna do arquivo a um campo do cadastro. Nada é gravado antes da sua confirmação.
                </p>
            </div>

            {failed ? (
                <div className="mb-4 flex items-start gap-3 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-500/30 dark:bg-red-500/10 dark:text-red-200">
                    <Icon name="circle-exclamation" className="mt-0.5" />
                    <div>
                        <div className="font-semibold">Não foi possível ler {run.file?.name}</div>
                        <div>{run.message}</div>
                    </div>
                </div>
            ) : null}

            <FileDropzone
                accept={IMPORT_ACCEPT}
                multiple={false}
                hint="Arraste o arquivo aqui ou clique para selecionar"
                caption="Excel (.xlsx), CSV ou JSON"
                onFiles={(files) => files[0] && start(files[0])}
            />

            <div className="mt-6 grid gap-3 sm:grid-cols-3">
                {FORMATS.map((format) => (
                    <div key={format.label} className="flex items-center gap-3 rounded-xl border border-gray-200 px-4 py-3 dark:border-gray-800">
                        <Icon name={format.icon} className={`text-xl ${format.color}`} />
                        <div>
                            <div className="text-sm font-medium text-gray-900 dark:text-gray-100">{format.label}</div>
                            <div className="text-xs text-gray-500 dark:text-gray-400">{format.detail}</div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gray-50 px-4 py-3 text-sm dark:bg-gray-900">
                <div className="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                    <Icon name="lightbulb" className="text-amber-500" />
                    Comece pelo modelo: ele já traz as colunas com os nomes certos.
                </div>
                <button
                    type="button"
                    className="inline-flex items-center gap-2 font-semibold text-indigo-600 hover:text-indigo-500"
                    onClick={() => openExport(route('imports.template', config.entity))}
                >
                    <Icon name="download" />
                    Baixar modelo
                </button>
            </div>
        </div>
    );
}

/**
 * Aba e linha do cabeçalho, exibidas no topo do de/para (mudar qualquer um relê o arquivo).
 */
export function ImportSourceBar({ run, sheet, headerRow, onSheet, onHeaderRow, disabled }) {
    return (
        <div className="flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm dark:border-gray-800 dark:bg-gray-900">
            <div className="flex min-w-0 items-center gap-3">
                <Icon name={run.format === 'json' ? 'file-code' : run.format === 'csv' ? 'file-csv' : 'file-excel'} className="text-xl text-green-600" />
                <div className="min-w-0">
                    <div className="truncate font-medium text-gray-900 dark:text-gray-100">{run.file?.name}</div>
                    <div className="text-xs text-gray-500">
                        {formatBytes(run.file?.size)} · {Number(run.total_rows ?? 0).toLocaleString('pt-BR')} linhas · {run.headers.length} colunas
                    </div>
                </div>
            </div>

            {run.sheets?.length > 1 ? (
                <label className="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                    Aba
                    <select
                        className="rounded-lg border-gray-300 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900"
                        value={sheet ?? ''}
                        disabled={disabled}
                        onChange={(event) => onSheet(event.target.value)}
                    >
                        {run.sheets.map((name) => <option key={name} value={name}>{name}</option>)}
                    </select>
                </label>
            ) : null}

            {run.format !== 'json' ? (
                <label className="flex items-center gap-2 text-gray-600 dark:text-gray-300" title="Linha da planilha onde estão os nomes das colunas">
                    Cabeçalho na linha
                    <input
                        type="number"
                        min={1}
                        max={50}
                        className="w-16 rounded-lg border-gray-300 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900"
                        value={headerRow}
                        disabled={disabled}
                        onChange={(event) => onHeaderRow(Math.max(1, Number(event.target.value) || 1))}
                    />
                </label>
            ) : null}
        </div>
    );
}
