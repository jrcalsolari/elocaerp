import MarkdownContent from '@/Components/Construtor/MarkdownContent';
import Icon from '@/Components/Icon';
import { useCallback, useId, useRef, useState } from 'react';

const MODES = [
    { id: 'source', label: 'Fonte', icon: 'code' },
    { id: 'preview', label: 'Resultado', icon: 'eye' },
    { id: 'split', label: 'Lado a lado', icon: 'columns' },
];

/**
 * Campo de instruções com Markdown: edição em fonte, prévia renderizada ou split.
 */
export default function MarkdownInstructionField({
    value,
    onChange,
    placeholder = '',
    hasError = false,
    minRows = 10,
    id: idProp,
    defaultMode = 'split',
    showLegend = true,
}) {
    const generatedId = useId();
    const fieldId = idProp ?? generatedId;
    const textareaRef = useRef(null);
    const [mode, setMode] = useState(defaultMode);

    const insertAtCursor = useCallback(
        (snippet) => {
            const el = textareaRef.current;
            if (!el) {
                onChange(`${value ?? ''}${snippet}`);

                return;
            }

            const start = el.selectionStart ?? value?.length ?? 0;
            const end = el.selectionEnd ?? start;
            const next = `${(value ?? '').slice(0, start)}${snippet}${(value ?? '').slice(end)}`;
            onChange(next);

            requestAnimationFrame(() => {
                el.focus();
                const pos = start + snippet.length;
                el.setSelectionRange(pos, pos);
            });
        },
        [onChange, value],
    );

    const borderClass = hasError
        ? 'border-rose-300 ring-rose-200 dark:border-rose-700'
        : 'border-gray-200 focus-within:border-indigo-400 focus-within:ring-indigo-200 dark:border-gray-600 dark:focus-within:ring-indigo-900';

    return (
        <div className="flex flex-col gap-2">
            <motionMdToolbar fieldId={fieldId} mode={mode} onMode={setMode} onInsert={insertAtCursor} />
            <motionMdPanel borderClass={borderClass} mode={mode}>
                {(mode === 'source' || mode === 'split') && (
                    <textarea
                        ref={textareaRef}
                        id={fieldId}
                        rows={minRows}
                        value={value ?? ''}
                        onChange={(e) => onChange(e.target.value)}
                        placeholder={placeholder}
                        spellCheck
                        className={`min-h-[12rem] w-full resize-y bg-white px-3 py-2.5 font-mono text-[13px] leading-relaxed text-gray-800 placeholder:text-gray-400 focus:outline-none dark:bg-gray-950 dark:text-gray-100 ${
                            mode === 'split' ? 'border-b border-gray-200 lg:border-b-0 lg:border-r dark:border-gray-700' : ''
                        }`}
                    />
                )}
                {(mode === 'preview' || mode === 'split') && (
                    <motionMdPreview mode={mode} value={value} />
                )}
            </motionMdPanel>
            {showLegend && (
                <p className="text-[11px] text-gray-400 dark:text-gray-500">
                    Markdown: **negrito**, listas com <code className="rounded bg-gray-100 px-1 dark:bg-gray-800">- item</code>, blocos com{' '}
                    <code className="rounded bg-gray-100 px-1 dark:bg-gray-800">```</code>
                </p>
            )}
        </div>
    );
}

function motionMdToolbar({ fieldId, mode, onMode, onInsert }) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800/80">
                {MODES.map((m) => (
                    <button
                        key={m.id}
                        type="button"
                        onClick={() => onMode(m.id)}
                        className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-xs font-medium transition ${
                            mode === m.id
                                ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-900 dark:text-white'
                                : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-gray-200'
                        }`}
                        aria-pressed={mode === m.id}
                    >
                        <Icon name={m.icon} className="h-3.5 w-3.5" />
                        <span className="hidden sm:inline">{m.label}</span>
                    </button>
                ))}
            </div>
            <div className="flex flex-wrap gap-1">
                <ToolbarButton title="Negrito" onClick={() => onInsert('**texto**')}>
                    B
                </ToolbarButton>
                <ToolbarButton title="Lista" onClick={() => onInsert('\n- item\n')}>
                    •
                </ToolbarButton>
                <ToolbarButton title="Código inline" onClick={() => onInsert('`código`')}>
                    {'</>'}
                </ToolbarButton>
                <ToolbarButton title="Bloco de código" onClick={() => onInsert('\n```\n\n```\n')}>
                    {'{ }'}
                </ToolbarButton>
            </div>
            <label htmlFor={fieldId} className="sr-only">
                Instruções em Markdown
            </label>
        </div>
    );
}

function ToolbarButton({ children, onClick, title }) {
    return (
        <button
            type="button"
            title={title}
            onClick={onClick}
            className="rounded-md border border-gray-200 bg-white px-2 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-200 dark:hover:bg-gray-800"
        >
            {children}
        </button>
    );
}

function motionMdPanel({ borderClass, mode, children }) {
    return (
        <div
            className={`overflow-hidden rounded-xl border shadow-sm ring-1 ring-transparent focus-within:ring-2 ${borderClass} ${
                mode === 'split' ? 'grid lg:grid-cols-2' : ''
            }`}
        >
            {children}
        </div>
    );
}

function motionMdPreview({ mode, value }) {
    const trimmed = (value ?? '').trim();

    return (
        <motionMdPreviewScroll mode={mode}>
            {trimmed === '' ? (
                <p className="text-sm italic text-gray-400 dark:text-gray-500">Nada para visualizar ainda.</p>
            ) : (
                <MarkdownContent text={value} className="text-gray-700 dark:text-gray-200" />
            )}
        </motionMdPreviewScroll>
    );
}

function motionMdPreviewScroll({ mode, children }) {
    return (
        <div
            className={`form-canvas overflow-y-auto px-4 py-3 ${
                mode === 'split' ? 'min-h-[12rem] max-h-[28rem]' : 'min-h-[12rem]'
            }`}
        >
            {children}
        </div>
    );
}
