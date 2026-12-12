import AiAssistantDrawer from '@/Components/Ai/AiAssistantDrawer';
import { useAiAssistant } from '@/hooks/useAiAssistant';
import { visibleAiMessages } from '@/utils/aiMessages';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useMemo, useRef } from 'react';

const SUGGESTIONS = [
    'O que preciso corrigir para reenviar a NF-e?',
    'Pode corrigir no cadastro por mim?',
    'Quero reenviar a nota depois da correção.',
];

function buildContext({ bootstrap }) {
    return {
        route: 'fiscal.rejection',
        selected_agent: 'fiscal-nfe-rejection',
        fiscal_document_id: bootstrap.fiscal_document_id,
        commercial_document_id: bootstrap.commercial_document_id ?? undefined,
        rejection_detail: bootstrap.rejection?.detail ?? undefined,
        entities: bootstrap.entities ?? undefined,
    };
}

export default function FiscalRejectionAssistant({
    open,
    onClose,
    bootstrap,
    onBillResult,
    onReload,
    zIndexClass = 'z-[10030]',
}) {
    const context = useMemo(
        () => (bootstrap ? buildContext({ bootstrap }) : {}),
        [bootstrap],
    );

    const seededRef = useRef(false);

    const handleUiActions = useCallback((actions) => {
        actions.forEach((action) => {
            switch (action.type) {
                case 'sale_bill_result':
                    onBillResult?.(action.payload);
                    break;
                case 'reload_workspace':
                    onReload?.();
                    router.reload({ preserveScroll: true });
                    break;
                default:
                    break;
            }
        });
    }, [onBillResult, onReload]);

    const {
        setOpen: setDrawerOpen,
        send,
        processing,
        open: drawerOpen,
        conversation,
        conversations,
        historyOpen,
        setHistoryOpen,
        loadingHistory,
        messages,
        streamingText,
        processingMode,
        error,
        pendingApprovals,
        confirm,
        reject,
        startNewConversation,
        selectConversation,
    } = useAiAssistant({ context, onUiActions: handleUiActions });

    useEffect(() => {
        if (! open) {
            seededRef.current = false;

            return;
        }

        setDrawerOpen(true);
    }, [open, setDrawerOpen]);

    useEffect(() => {
        if (! open || ! bootstrap || seededRef.current || processing) {
            return;
        }

        seededRef.current = true;

        const intro = [
            'Explique em linguagem simples o que causou a rejeição desta NF-e e o passo a passo do que fazer no Gestão Hub.',
            'Se algo puder ser corrigido automaticamente no cadastro (filial, cliente, produto, tributação), diga o que você faria e PERGUNTE se eu autorizo — só altere depois da minha confirmação na tela.',
            bootstrap.rejection?.detail ? `Motivo SEFAZ: ${bootstrap.rejection.detail}` : null,
        ].filter(Boolean).join('\n');

        void send(intro, { uiHidden: true });
    }, [open, bootstrap, processing, send]);

    const visibleMessages = useMemo(() => visibleAiMessages(messages), [messages]);

    if (! bootstrap) {
        return null;
    }

    const rejectionLine = bootstrap.rejection?.detail ?? 'Rejeição SEFAZ';

    return (
        <AiAssistantDrawer
            open={drawerOpen}
            onClose={() => {
                setDrawerOpen(false);
                onClose?.();
            }}
            conversationId={conversation?.id ?? null}
            conversations={conversations}
            historyOpen={historyOpen}
            loadingHistory={loadingHistory}
            onToggleHistory={(value) => setHistoryOpen(typeof value === 'boolean' ? value : ! historyOpen)}
            onNewConversation={startNewConversation}
            onSelectConversation={selectConversation}
            messages={visibleMessages}
            streamingText={streamingText}
            processing={processing}
            processingMode={processingMode}
            error={error}
            pendingApprovals={pendingApprovals}
            onSend={send}
            onConfirm={confirm}
            onReject={reject}
            context={context}
            title="Como resolver a rejeição"
            subtitle={rejectionLine}
            suggestions={SUGGESTIONS}
            zIndexClass={zIndexClass}
            emptyHint="Análise concluída em segundo plano. Use as sugestões abaixo ou digite o que deseja — por exemplo, peça para corrigir o cadastro ou reenviar a nota."
        />
    );
}
