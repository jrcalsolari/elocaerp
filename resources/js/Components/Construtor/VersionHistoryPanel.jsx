import { useConfirm } from '@/Components/ConfirmDialog';
import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { formatDateTime } from '@/utils/datetime';
import { fetchVersionFiles } from '@/utils/construtorApi';
import { useEffect, useMemo, useState } from 'react';

const MAX_DIFF_LINES = 1500;

/**
 * Diff de linhas (LCS) entre duas versões de um arquivo; arquivos enormes caem para "substituído".
 */
function lineDiff(before = '', after = '') {
    const a = before === '' ? [] : before.split('\n');
    const b = after === '' ? [] : after.split('\n');

    if (a.length * b.length > MAX_DIFF_LINES * MAX_DIFF_LINES) {
        return [...a.map((text) => ({ type: 'del', text })), ...b.map((text) => ({ type: 'add', text }))];
    }

    const table = Array.from({ length: a.length + 1 }, () => new Uint16Array(b.length + 1));

    for (let i = a.length - 1; i >= 0; i -= 1) {
        for (let j = b.length - 1; j >= 0; j -= 1) {
            table[i][j] = a[i] === b[j] ? table[i + 1][j + 1] + 1 : Math.max(table[i + 1][j], table[i][j + 1]);
        }
    }

    const rows = [];
    let i = 0;
    let j = 0;

    while (i < a.length && j < b.length) {
        if (a[i] === b[j]) {
            rows.push({ type: 'same', text: a[i] });
            i += 1;
            j += 1;
        } else if (table[i + 1][j] >= table[i][j + 1]) {
            rows.push({ type: 'del', text: a[i] });
            i += 1;
        } else {
            rows.push({ type: 'add', text: b[j] });
            j += 1;
        }
    }

    a.slice(i).forEach((text) => rows.push({ type: 'del', text }));
    b.slice(j).forEach((text) => rows.push({ type: 'add', text }));

    return rows;
}

/** Mantém só as linhas alteradas e 2 linhas de contexto ao redor. */
function compact(rows) {
    const keep = new Set();

    rows.forEach((row, index) => {
        if (row.type !== 'same') {
            for (let k = Math.max(0, index - 2); k <= Math.min(rows.length - 1, index + 2); k += 1) {
                keep.add(k);
            }
        }
    });

    const result = [];
    let skipped = false;

    rows.forEach((row, index) => {
        if (keep.has(index)) {
            result.push(row);
            skipped = false;
        } else if (!skipped) {
            result.push({ type: 'gap' });
            skipped = true;
        }
    });

    return result;
}

function FileDiff({ path, before, after, showFull }) {
    const rows = useMemo(() => {
        const diff = lineDiff(before ?? '', after ?? '');

        return showFull ? diff : compact(diff);
    }, [before, after, showFull]);

    const added = rows.filter((row) => row.type === 'add').length;
    const removed = rows.filter((row) => row.type === 'del').length;

    return (
        <div className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
            <div className="flex items-center justify-between bg-gray-50 px-3 py-1.5 text-xs dark:bg-gray-800">
                <span className="font-mono font-medium text-gray-700 dark:text-gray-200">{path}</span>
                <span>
                    <span className="text-emerald-600">+{added}</span>
                    <span className="ml-2 text-red-600">−{removed}</span>
                </span>
            </div>
            <pre className="max-h-[50vh] overflow-auto bg-white text-[11px] leading-5 dark:bg-gray-950">
                {rows.map((row, index) => {
                    if (row.type === 'gap') {
                        return <div key={index} className="bg-gray-50 px-3 text-gray-400 dark:bg-gray-900">⋯</div>;
                    }

                    const tone = row.type === 'add'
                        ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200'
                        : row.type === 'del'
                          ? 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-200'
                          : 'text-gray-600 dark:text-gray-400';

                    return (
                        <div key={index} className={`whitespace-pre px-3 ${tone}`}>
                            {row.type === 'add' ? '+ ' : row.type === 'del' ? '− ' : '  '}
                            {row.text}
                        </div>
                    );
                })}
            </pre>
        </div>
    );
}

/**
 * Histórico de versões da tela: ver o que mudou em cada uma (diff) e restaurar.
 */
export default function VersionHistoryPanel({ pageId, versions = [], open, onClose, onRestore, error: restoreError = null }) {
    const [selected, setSelected] = useState(null);
    const [detail, setDetail] = useState(null);
    const [loading, setLoading] = useState(false);
    const [showFull, setShowFull] = useState(false);
    const [error, setError] = useState(null);
    const confirm = useConfirm();

    useEffect(() => {
        if (open && !selected && versions.length > 0) {
            setSelected(versions[0]);
        }
    }, [open, selected, versions]);

    useEffect(() => {
        if (!open || !selected) {
            return;
        }

        let cancelled = false;
        setLoading(true);
        setError(null);

        fetchVersionFiles(pageId, selected.id)
            .then((data) => !cancelled && setDetail(data))
            .catch(() => !cancelled && setError('Não foi possível carregar esta versão.'))
            .finally(() => !cancelled && setLoading(false));

        return () => {
            cancelled = true;
        };
    }, [open, pageId, selected]);

    const paths = useMemo(() => {
        if (!detail) {
            return [];
        }

        return [...new Set([...Object.keys(detail.previous_files ?? {}), ...Object.keys(detail.files ?? {})])]
            .filter((path) => (detail.previous_files?.[path] ?? null) !== (detail.files?.[path] ?? null) || showFull);
    }, [detail, showFull]);

    const restore = async () => {
        const accepted = await confirm({
            title: `Restaurar a versão ${selected.version}?`,
            message: 'A tela volta a ficar como nesta versão. A versão atual continua no histórico.',
            confirmLabel: 'Restaurar',
        });

        if (accepted) {
            onRestore(selected);
        }
    };

    return (
        <Modal show={open} onClose={onClose} maxWidth="6xl" usePortal zIndex={250}>
            <div className="flex h-[80vh] min-h-0 flex-col bg-white dark:bg-gray-900">
                {restoreError && <p className="border-b border-red-200 bg-red-50 px-4 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">{restoreError}</p>}
                <div className="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                    <h2 className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                        <Icon name="clock-rotate-left" className="mr-2" />
                        Histórico de versões
                    </h2>
                    <button type="button" onClick={onClose} className="text-gray-400 hover:text-gray-600" aria-label="Fechar">
                        <Icon name="xmark" />
                    </button>
                </div>
                <div className="grid min-h-0 flex-1 grid-cols-[16rem_1fr]">
                    <ul className="min-h-0 overflow-y-auto border-r border-gray-200 dark:border-gray-700">
                        {versions.length === 0 && <li className="p-4 text-xs text-gray-500">Nenhuma versão ainda.</li>}
                        {versions.map((version, index) => (
                            <li key={version.id}>
                                <button
                                    type="button"
                                    onClick={() => setSelected(version)}
                                    className={`block w-full px-3 py-2 text-left text-xs transition ${selected?.id === version.id ? 'bg-indigo-50 dark:bg-indigo-950/50' : 'hover:bg-gray-50 dark:hover:bg-gray-800'}`}
                                >
                                    <span className="font-semibold text-gray-800 dark:text-gray-100">
                                        Versão {version.version}
                                        {index === 0 && <span className="ml-1 rounded bg-emerald-100 px-1 text-[10px] text-emerald-700">atual</span>}
                                    </span>
                                    <span className="mt-0.5 line-clamp-2 block text-gray-600 dark:text-gray-300">{version.prompt || 'Sem descrição'}</span>
                                    <span className="mt-0.5 block text-[10px] text-gray-400">{version.created_at ? formatDateTime(version.created_at) : ''}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                    <div className="flex min-h-0 flex-col">
                        {selected && (
                            <div className="flex items-center justify-between gap-2 border-b border-gray-200 px-4 py-2 dark:border-gray-700">
                                <label className="flex items-center gap-2 text-xs text-gray-600 dark:text-gray-300">
                                    <input type="checkbox" checked={showFull} onChange={(event) => setShowFull(event.target.checked)} />
                                    Mostrar arquivo completo
                                </label>
                                <div className="flex gap-2">
                                    <SecondaryButton type="button" onClick={onClose}>Fechar</SecondaryButton>
                                    {selected.id !== versions[0]?.id && (
                                        <PrimaryButton type="button" onClick={restore}>Restaurar esta versão</PrimaryButton>
                                    )}
                                </div>
                            </div>
                        )}
                        <div className="min-h-0 flex-1 space-y-3 overflow-y-auto p-4">
                            {loading && <p className="text-xs text-gray-500">Carregando…</p>}
                            {error && <p className="text-xs text-red-600">{error}</p>}
                            {!loading && detail && paths.length === 0 && (
                                <p className="text-xs text-gray-500">Nenhuma diferença de código em relação à versão anterior.</p>
                            )}
                            {!loading && detail && paths.map((path) => (
                                <FileDiff
                                    key={path}
                                    path={path}
                                    before={detail.previous_files?.[path]}
                                    after={detail.files?.[path]}
                                    showFull={showFull}
                                />
                            ))}
                        </div>
                    </div>
                </div>
            </div>
        </Modal>
    );
}
