import axios from 'axios';

export async function sendPrintLayoutStudioChat({
    layoutId,
    message,
    design,
    conversationId = null,
    selectedBlockId = null,
    activeRegion = null,
    activeVariant = null,
}) {
    const response = await axios.post(
        route('settings.print-layouts.studio.chat', layoutId),
        {
            message,
            design,
            conversation_id: conversationId,
            selected_block_id: selectedBlockId,
            active_region: activeRegion,
            active_variant: activeVariant,
        },
        {
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
            },
        },
    );

    return response.data;
}

export async function fetchPrintLayoutStudioConversations(layoutId) {
    const response = await axios.get(
        route('settings.print-layouts.studio.chat.conversations', layoutId),
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function createPrintLayoutStudioConversation(layoutId) {
    const response = await axios.post(
        route('settings.print-layouts.studio.chat.conversations.store', layoutId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function loadPrintLayoutStudioConversation(layoutId, conversationId) {
    const response = await axios.get(
        route('settings.print-layouts.studio.chat.conversations.show', {
            printLayout: layoutId,
            conversation: conversationId,
        }),
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}
