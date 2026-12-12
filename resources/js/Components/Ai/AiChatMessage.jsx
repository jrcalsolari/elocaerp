import AiMarkdown from '@/Components/Ai/AiMarkdown';
import CopilotResultBlocks from '@/Components/Ai/Copilot/blocks/CopilotResultBlocks';
import Icon from '@/Components/Icon';
import { formatMessageTimestamp } from '@/utils/datetime';
import { useState } from 'react';

function CopyButton({ text }) {
    const [copied, setCopied] = useState(false);

    if (! text) {
        return null;
    }

    const copy = async () => {
        try {
            await navigator.clipboard.writeText(text);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 1600);
        } catch {
            // Clipboard indisponível (contexto não seguro) — sem feedback.
        }
    };

    return (
        <button
            type="button"
            onClick={copy}
            className={`inline-flex items-center gap-1 rounded-md px-1.5 py-0.5 text-[10px] font-medium transition ${
                copied
                    ? 'text-emerald-600 dark:text-emerald-400'
                    : 'text-gray-400 opacity-0 hover:bg-gray-100 hover:text-gray-700 focus:opacity-100 group-hover:opacity-100 dark:hover:bg-gray-800 dark:hover:text-gray-200'
            }`}
            title="Copiar resposta"
        >
            <Icon name={copied ? 'check' : 'copy'} />
            {copied ? 'Copiado' : 'Copiar'}
        </button>
    );
}

function formatLabel(format) {
    return ({
        xlsx: 'Excel',
        csv: 'CSV',
        txt: 'TXT',
        pdf: 'PDF',
    })[format] ?? String(format ?? 'Arquivo').toUpperCase();
}

function DownloadOfferCard({ action }) {
    if (! action?.url) {
        return null;
    }

    return (
        <a
            href={action.url}
            download={action.filename ?? undefined}
            className="mt-3 flex items-center gap-3 rounded-xl border border-indigo-200 bg-indigo-50/80 px-4 py-3 text-sm text-indigo-950 transition hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-100 dark:hover:bg-indigo-900/50"
        >
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-600 text-white">
                <Icon name="file-arrow-down" className="text-sm" />
            </span>
            <span className="min-w-0">
                <span className="block font-semibold">Baixar {formatLabel(action.format)}</span>
                <span className="block truncate text-xs text-indigo-800/80 dark:text-indigo-200/80">
                    {action.filename ?? 'Exportação'}
                </span>
            </span>
        </a>
    );
}

function MessageTimestamp({ value, align = 'start' }) {
    const label = formatMessageTimestamp(value);

    return (
        <time
            dateTime={value ?? undefined}
            title={value ? new Date(value).toLocaleString('pt-BR') : undefined}
            className={`mt-1 block px-1 text-[10px] tabular-nums leading-none text-gray-400/90 dark:text-gray-500 ${
                align === 'end' ? 'text-right' : 'text-left'
            }`}
        >
            {label}
        </time>
    );
}

export default function AiChatMessage({ message }) {
    const isUser = message.role === 'user';
    const timestamp = message.created_at ?? null;
    const downloadActions = (message.metadata?.ui_actions ?? []).filter(
        (action) => action?.type === 'offer_download' && action?.url && ! String(action.url).startsWith('sandbox:'),
    );

    const capability = message.metadata?.capability ?? null;
    const blocks = Array.isArray(message.metadata?.blocks) ? message.metadata.blocks : [];

    if (isUser) {
        return (
            <div className="copilot-animate-bubble-in flex flex-col items-end pl-10">
                <div className="max-w-[85%] rounded-2xl rounded-tr-md bg-gradient-to-br from-indigo-600 via-violet-600 to-fuchsia-600 px-4 py-2.5 text-sm text-white shadow-md shadow-violet-500/20">
                    {capability ? (
                        <p className="flex items-center gap-2 leading-relaxed">
                            <span className="flex h-5 w-5 shrink-0 items-center justify-center rounded-md bg-white/20">
                                <Icon name={capability.icon ?? 'wand-magic-sparkles'} className="text-[10px]" />
                            </span>
                            <span className="whitespace-pre-wrap">{message.content}</span>
                        </p>
                    ) : (
                        <p className="whitespace-pre-wrap leading-relaxed">{message.content}</p>
                    )}
                </div>
                <MessageTimestamp value={timestamp} align="end" />
            </div>
        );
    }

    return (
        <div className="copilot-animate-bubble-in group flex items-start gap-2.5 pr-6">
            <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-indigo-500 via-violet-500 to-fuchsia-500 text-white shadow-md shadow-violet-500/25">
                <Icon name="wand-magic-sparkles" className="text-xs" />
            </span>
            <div className={`min-w-0 ${blocks.length > 0 ? 'w-full max-w-full' : 'max-w-[90%]'}`}>
                <div className="rounded-2xl rounded-tl-md border border-gray-200/70 bg-white px-4 py-3 text-sm text-gray-800 shadow-sm dark:border-gray-700/70 dark:bg-gray-800/90 dark:text-gray-100">
                    <AiMarkdown content={message.content} />
                    <CopilotResultBlocks blocks={blocks} messageId={message.id} />
                    {downloadActions.map((action, index) => (
                        <DownloadOfferCard key={`${action.url}-${index}`} action={action} />
                    ))}
                </div>
                <div className="mt-1 flex items-center gap-1">
                    <MessageTimestamp value={timestamp} />
                    <CopyButton text={message.content} />
                </div>
            </div>
        </div>
    );
}
