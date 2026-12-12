import Icon from '@/Components/Icon';
import { useState } from 'react';

/**
 * Valor somente leitura com botão de copiar (URL, segredo, snippets).
 */
export default function CopyField({ value, label = null, mono = true, masked = false, tone = 'default' }) {
    const [copied, setCopied] = useState(false);
    const [revealed, setRevealed] = useState(!masked);

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(value ?? '');
            setCopied(true);
            setTimeout(() => setCopied(false), 1600);
        } catch {
            setCopied(false);
        }
    };

    const tones = {
        default: 'border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900',
        highlight: 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40',
    };

    return (
        <div>
            {label && <p className="mb-1 text-xs font-medium text-gray-600 dark:text-gray-300">{label}</p>}
            <div className={`flex items-center gap-2 rounded-lg border px-3 py-2 ${tones[tone]}`}>
                <span className={`min-w-0 flex-1 truncate text-sm text-gray-800 dark:text-gray-100 ${mono ? 'font-mono' : ''}`}>
                    {revealed ? value : '•'.repeat(Math.min(32, (value ?? '').length || 24))}
                </span>
                {masked && (
                    <button type="button" onClick={() => setRevealed((current) => !current)} className="rounded p-1 text-gray-400 hover:text-gray-700" title={revealed ? 'Ocultar' : 'Mostrar'}>
                        <Icon name={revealed ? 'eye-slash' : 'eye'} />
                    </button>
                )}
                <button
                    type="button"
                    onClick={copy}
                    className={`inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs font-medium transition ${copied ? 'bg-emerald-100 text-emerald-700' : 'bg-white text-gray-600 ring-1 ring-gray-200 hover:text-indigo-700 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700'}`}
                >
                    <Icon name={copied ? 'check' : 'copy'} />
                    {copied ? 'Copiado' : 'Copiar'}
                </button>
            </div>
        </div>
    );
}
