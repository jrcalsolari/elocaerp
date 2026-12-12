import AiAssistantDrawer from '@/Components/Ai/AiAssistantDrawer';
import CopilotLauncher from '@/Components/Ai/CopilotLauncher';
import { useAiAssistant } from '@/hooks/useAiAssistant';
import { useCopilotHotkey } from '@/hooks/useCopilotHotkey';
import { defaultVisibleColumnKeys, loadVisibleColumnKeys } from '@/utils/listColumns';
import { useEffect, useRef, useState } from 'react';

function resolveVisibleColumnKeys(visibleColumnKeys, columnStorageKey, tableColumns) {
    if (Array.isArray(visibleColumnKeys) && visibleColumnKeys.length > 0) {
        return visibleColumnKeys;
    }

    if (columnStorageKey && Array.isArray(tableColumns) && tableColumns.length > 0) {
        return loadVisibleColumnKeys(
            columnStorageKey,
            tableColumns,
            defaultVisibleColumnKeys(tableColumns),
        );
    }

    return [];
}

function mergeAssistantContext(context, visibleColumnKeys, columnStorageKey, tableColumns, record, selectedIds) {
    const base = typeof context === 'function' ? { ...(context() ?? {}) } : { ...(context ?? {}) };
    const keys = resolveVisibleColumnKeys(visibleColumnKeys, columnStorageKey, tableColumns);

    if (keys.length > 0) {
        base.visible_columns = keys;
    }

    if (record?.entity_type && record?.id) {
        base.record = { entity_type: record.entity_type, id: String(record.id) };
    }

    if (Array.isArray(selectedIds) && selectedIds.length > 0) {
        base.selected_ids = selectedIds.slice(0, 200).map(String);
    }

    return base;
}

export default function ScreenListAssistant({
    context,
    visibleColumnKeys = null,
    columnStorageKey = null,
    tableColumns = [],
    title = 'Assistente IA',
    subtitle = null,
    suggestions = [],
    emptyHint = null,
    tooltip = title,
    onUiActions,
    dataTour = null,
    record = null,
    selectedIds = null,
}) {
    const hasColumnSource = (visibleColumnKeys?.length ?? 0) > 0
        || (columnStorageKey && tableColumns.length > 0);
    const hasScopeSource = Boolean(record?.id) || (selectedIds?.length ?? 0) > 0;

    const resolvedContext = typeof context === 'function' || hasColumnSource || hasScopeSource
        ? () => mergeAssistantContext(context, visibleColumnKeys, columnStorageKey, tableColumns, record, selectedIds)
        : context;

    const assistant = useAiAssistant({ context: resolvedContext, onUiActions });
    const anchorRef = useRef(null);
    const [unread, setUnread] = useState(false);
    const wasProcessingRef = useRef(assistant.processing);
    const screenKey = (typeof resolvedContext === 'function' ? resolvedContext() : resolvedContext)?.route ?? title;
    const resolvedSuggestions = assistant.agentSuggestions.length > 0 ? assistant.agentSuggestions : suggestions;

    useEffect(() => {
        if (wasProcessingRef.current && ! assistant.processing && ! assistant.open) {
            setUnread(true);
        }

        wasProcessingRef.current = assistant.processing;
    }, [assistant.processing, assistant.open]);

    useEffect(() => {
        if (assistant.open) {
            setUnread(false);
        }
    }, [assistant.open]);

    useCopilotHotkey({
        anchorRef,
        open: assistant.open,
        onOpen: () => assistant.setOpen(true),
        onClose: () => assistant.setOpen(false),
    });

    return (
        <>
            <CopilotLauncher
                ref={anchorRef}
                screenKey={screenKey}
                open={assistant.open}
                processing={assistant.processing}
                unread={unread}
                tooltip={tooltip}
                title={title}
                introDescription={subtitle ? `${subtitle} em linguagem natural — é só pedir, sem sair desta tela.` : null}
                suggestions={resolvedSuggestions}
                onOpen={() => assistant.setOpen(true)}
                onPickSuggestion={(suggestion) => {
                    assistant.setOpen(true);
                    assistant.send(suggestion);
                }}
                dataTour={dataTour}
                elevated={Boolean(record?.id)}
            />

            <AiAssistantDrawer
                open={assistant.open}
                onClose={() => assistant.setOpen(false)}
                conversationId={assistant.conversation?.id ?? null}
                conversations={assistant.conversations}
                historyOpen={assistant.historyOpen}
                loadingHistory={assistant.loadingHistory}
                onToggleHistory={(value) => assistant.setHistoryOpen(typeof value === 'boolean' ? value : !assistant.historyOpen)}
                onNewConversation={assistant.startNewConversation}
                onSelectConversation={assistant.selectConversation}
                messages={assistant.messages}
                processing={assistant.processing}
                processingMode={assistant.processingMode}
                error={assistant.error}
                pendingApprovals={assistant.pendingApprovals}
                onSend={assistant.send}
                onConfirm={assistant.confirm}
                onReject={assistant.reject}
                context={typeof resolvedContext === 'function' ? resolvedContext() : resolvedContext}
                title={title}
                subtitle={subtitle}
                suggestions={resolvedSuggestions}
                emptyHint={emptyHint}
                zIndexClass="z-[220]"
                capabilities={assistant.capabilities}
                runningCapability={assistant.runningCapability}
                onRunCapability={assistant.runCapability}
                loadCapabilityOptions={assistant.loadCapabilityOptions}
                savedTools={assistant.savedTools}
                streamingText={assistant.streamingText}
                onRefreshSavedTools={assistant.refreshSavedTools}
                onOpenSavedTool={assistant.openSavedTool}
            />
        </>
    );
}
