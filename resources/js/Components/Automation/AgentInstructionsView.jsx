import MarkdownContent from '@/Components/Construtor/MarkdownContent';
import Icon from '@/Components/Icon';
import { useState } from 'react';

/**
 * Leitura das instruções no card: resultado renderizado ou fonte bruta.
 */
export default function AgentInstructionsView({ instructions }) {
    const [expanded, setExpanded] = useState(false);
    const [mode, setMode] = useState('preview');
    const text = instructions ?? '';
    const isLong = text.length > 280 || text.split('\n').length > 6;

    return (
        <div className="rounded-xl border border-gray-100 bg-gray-50/80 dark:border-gray-800 dark:bg-gray-800/40">
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-3 py-2 dark:border-gray-800">
                <span className="text-xs font-medium text-gray-500 dark:text-gray-400">Instruções do cargo</span>
                <div className="inline-flex rounded-md border border-gray-200 bg-white p-0.5 dark:border-gray-600 dark:bg-gray-900">
                    <ReadModeButton active={mode === 'preview'} onClick={() => setMode('preview')} label="Resultado" />
                    <ReadModeButton active={mode === 'source'} onClick={() => setMode('source')} label="Fonte" />
                </div>
            </div>
            <div className={`relative px-3 py-3 text-sm ${!expanded && isLong ? 'max-h-32 overflow-hidden' : ''}`}>
                {!expanded && isLong && (
                    <div
                        className="pointer-events-none absolute inset-x-0 bottom-0 h-12 bg-gradient-to-t from-gray-50 to-transparent dark:from-gray-900/90"
                        aria-hidden
                    />
                )}
                {mode === 'preview' ? (
                    <MarkdownContent text={text} className="text-gray-700 dark:text-gray-200" />
                ) : (
                    <pre className="overflow-x-auto whitespace-pre-wrap font-mono text-[12px] leading-relaxed text-gray-800 dark:text-gray-200">
                        {text || '—'}
                    </pre>
                )}
            </div>
            {isLong && (
                <button
                    type="button"
                    onClick={() => setExpanded((v) => !v)}
                    className="flex w-full items-center justify-center gap-1 border-t border-gray-100 py-2 text-xs font-medium text-indigo-600 hover:bg-white/60 dark:border-gray-800 dark:text-indigo-400 dark:hover:bg-gray-900/60"
                >
                    <Icon name={expanded ? 'chevron-up' : 'chevron-down'} className="h-3 w-3" />
                    {expanded ? 'Recolher' : 'Ver instruções completas'}
                </button>
            )}
        </div>
    );
}

function ReadModeButton({ active, onClick, label }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className={`rounded px-2 py-0.5 text-[11px] font-medium ${
                active ? 'bg-indigo-100 text-indigo-900 dark:bg-indigo-950 dark:text-indigo-100' : 'text-gray-500'
            }`}
        >
            {label}
        </button>
    );
}
