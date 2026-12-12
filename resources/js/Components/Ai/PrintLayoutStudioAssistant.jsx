import AiAssistantDrawer from '@/Components/Ai/AiAssistantDrawer';
import Icon from '@/Components/Icon';
import { usePrintLayoutAssistant } from '@/hooks/usePrintLayoutAssistant';
import { useCallback, useEffect } from 'react';

const SUGGESTIONS = [
    'Modernize este layout e deixe com cara profissional',
    'Versão compacta, com menos espaço em branco',
    'Reorganize: logo à esquerda e dados da empresa à direita',
    'Aplique visual clássico com tipografia serifada',
];

export default function PrintLayoutStudioAssistant({
    layoutId,
    getDesign,
    getSelection,
    onDesignApplied,
}) {
    const handleDesignApplied = useCallback((design) => {
        onDesignApplied?.(design);
    }, [onDesignApplied]);

    const assistant = usePrintLayoutAssistant({
        layoutId,
        getDesign,
        getSelection,
        onDesignApplied: handleDesignApplied,
    });

    useEffect(() => {
        if (! assistant.notice) {
            return undefined;
        }

        const timer = window.setTimeout(() => {
            assistant.clearNotice();
        }, 5000);

        return () => window.clearTimeout(timer);
    }, [assistant.notice, assistant.clearNotice]);

    return (
        <>
            <div className={`fixed bottom-6 right-6 z-40 transition ${assistant.open ? 'pointer-events-none scale-90 opacity-0' : 'opacity-100'}`}>
                <button
                    type="button"
                    onClick={() => assistant.setOpen(true)}
                    title="Assistente de layout"
                    aria-label="Assistente de layout"
                    className="group relative flex h-14 w-14 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 via-indigo-600 to-violet-600 text-white shadow-lg shadow-indigo-500/40 ring-4 ring-indigo-500/25 transition duration-200 hover:scale-105 hover:shadow-xl hover:shadow-indigo-500/50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-400"
                >
                    <span
                        aria-hidden
                        className="absolute inset-0 animate-ping rounded-full bg-indigo-400 opacity-20"
                    />
                    <span
                        aria-hidden
                        className="absolute -inset-1 rounded-full bg-gradient-to-br from-indigo-400/30 to-violet-500/30 blur-md"
                    />
                    <Icon name="robot" className="relative text-xl" />
                    <span className="pointer-events-none absolute right-full mr-3 hidden rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white shadow-lg group-hover:block dark:bg-gray-800">
                        Assistente de layout
                    </span>
                </button>
            </div>

            {assistant.notice && ! assistant.open && (
                <div className="fixed bottom-24 right-6 z-40 max-w-xs rounded-lg bg-gray-900 px-3 py-2 text-xs font-medium text-white shadow-lg dark:bg-gray-800">
                    {assistant.notice}
                </div>
            )}

            <AiAssistantDrawer
                open={assistant.open}
                onClose={() => assistant.setOpen(false)}
                conversationId={assistant.conversation?.id ?? null}
                conversations={assistant.conversations}
                historyOpen={assistant.historyOpen}
                loadingHistory={assistant.loadingHistory}
                onToggleHistory={(value) => assistant.setHistoryOpen(typeof value === 'boolean' ? value : ! assistant.historyOpen)}
                onNewConversation={assistant.startNewConversation}
                onSelectConversation={assistant.selectConversation}
                messages={assistant.messages}
                streamingText={assistant.streamingText ?? ''}
                processing={assistant.processing}
                processingMode={assistant.processingMode}
                error={assistant.error}
                notice={assistant.open ? assistant.notice : null}
                warnings={assistant.warnings}
                pendingApprovals={[]}
                onSend={assistant.send}
                onConfirm={() => {}}
                onReject={() => {}}
                context={{ print_layout_id: layoutId }}
                title="Assistente de layout"
                subtitle="Ajustes no layout de impressão"
                suggestions={SUGGESTIONS}
                emptyHint="Peça qualquer melhoria visual — modernizar, compactar, reorganizar, mudar tipografia. O canvas atualiza na hora; salve para persistir."
            />
        </>
    );
}
