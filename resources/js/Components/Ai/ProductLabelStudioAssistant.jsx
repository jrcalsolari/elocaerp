import AiAssistantDrawer from '@/Components/Ai/AiAssistantDrawer';
import Icon from '@/Components/Icon';
import { useAiAssistant } from '@/hooks/useAiAssistant';

const SUGGESTIONS = [
    'Adicione código de barras do SKU na base',
    'Coloque o nome do produto no topo em negrito',
    'Inclua QR com o GTIN no canto direito',
    'Redesenhe de forma compacta para térmica',
];

export default function ProductLabelStudioAssistant({
    labelId,
    getDesign,
    onDesignApplied,
    onReloadStudio,
}) {
    const context = () => ({
        route: 'settings.product-labels.studio',
        product_label_id: labelId,
        current_design: getDesign?.() ?? null,
    });

    const handleUiActions = (actions) => {
        actions.forEach((action) => {
            if (action.type === 'apply_design' && action.design && (! action.label_id || action.label_id === labelId)) {
                onDesignApplied?.(action.design);
            }

            if (action.type === 'reload_studio' && (! action.label_id || action.label_id === labelId)) {
                onReloadStudio?.();
            }
        });
    };

    const assistant = useAiAssistant({ context, onUiActions: handleUiActions });

    return (
        <>
            <div className={`absolute bottom-6 right-6 z-40 transition ${assistant.open ? 'pointer-events-none scale-90 opacity-0' : 'opacity-100'}`}>
                <button
                    type="button"
                    onClick={() => assistant.setOpen(true)}
                    title="Assistente de etiquetas"
                    aria-label="Assistente de etiquetas"
                    className="group relative flex h-14 w-14 items-center justify-center rounded-full bg-gradient-to-br from-indigo-500 via-indigo-600 to-violet-600 text-white shadow-lg shadow-indigo-500/40 ring-4 ring-indigo-500/25 transition duration-200 hover:scale-105 hover:shadow-xl hover:shadow-indigo-500/50 focus:outline-none focus-visible:ring-4 focus-visible:ring-indigo-400"
                >
                    <span aria-hidden className="absolute inset-0 animate-ping rounded-full bg-indigo-400 opacity-20" />
                    <span aria-hidden className="absolute -inset-1 rounded-full bg-gradient-to-br from-indigo-400/30 to-violet-500/30 blur-md" />
                    <Icon name="robot" className="relative text-xl" />
                    <span className="pointer-events-none absolute right-full mr-3 hidden rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white shadow-lg group-hover:block dark:bg-gray-800">
                        Assistente de etiquetas
                    </span>
                </button>
            </div>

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
                pendingApprovals={assistant.pendingApprovals}
                onSend={assistant.send}
                onConfirm={assistant.confirm}
                onReject={assistant.reject}
                context={{ route: 'settings.product-labels.studio', product_label_id: labelId }}
                title="Assistente de etiquetas"
                subtitle="Ajustes no designer"
                suggestions={SUGGESTIONS}
                emptyHint="Peça para adicionar, mover, redesenhar ou trocar placeholders. O canvas atualiza sozinho."
                zIndexClass="z-[240]"
            />
        </>
    );
}
