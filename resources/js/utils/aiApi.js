import axios from 'axios';

export async function sendAiMessage({ message, conversationId, context, uiHidden = false }) {
    const response = await axios.post(
        route('ai.chat.store'),
        {
            message,
            conversation_id: conversationId,
            context,
            ui_hidden: uiHidden,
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

export async function fetchAiConversations(context) {
    const response = await axios.get(route('ai.chat.conversations.index'), {
        params: { context },
        headers: { Accept: 'application/json' },
    });

    return response.data;
}

export async function createAiConversation(context, { reuse = false } = {}) {
    const response = await axios.post(
        route('ai.chat.conversations.store'),
        { context, reuse },
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function loadAiConversation(conversationId) {
    const response = await axios.get(route('ai.chat.conversations.show', conversationId), {
        headers: { Accept: 'application/json' },
    });

    return response.data;
}

export async function confirmAiAction(conversationId) {
    const response = await axios.post(
        route('ai.chat.confirm', conversationId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function fetchFiscalRejectionBootstrap(fiscalDocumentId) {
    const response = await axios.get(route('ai.fiscal-rejection.bootstrap'), {
        params: { fiscal_document_id: fiscalDocumentId },
        headers: { Accept: 'application/json' },
    });

    return response.data;
}

export async function rejectAiAction(conversationId) {
    const response = await axios.post(
        route('ai.chat.reject', conversationId),
        {},
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function transcribeAudio(blob) {
    const formData = new FormData();
    formData.append('audio', blob, 'recording.webm');

    const response = await axios.post(route('ai.chat.transcribe'), formData, {
        headers: {
            Accept: 'application/json',
            'Content-Type': 'multipart/form-data',
        },
    });

    return response.data;
}

export async function runAiCapability({ capability, conversationId, context, input = {} }) {
    const response = await axios.post(
        route('ai.chat.capabilities.run', capability),
        {
            conversation_id: conversationId,
            context,
            input,
        },
        { headers: { Accept: 'application/json', 'Content-Type': 'application/json' } },
    );

    return response.data;
}

export async function fetchAiCapabilityOptions(capability, context) {
    const response = await axios.get(route('ai.chat.capabilities.options', capability), {
        params: { context },
        headers: { Accept: 'application/json' },
    });

    return response.data?.options ?? {};
}

export async function fetchAiTools() {
    const response = await axios.get(route('ai.tools.index'), { headers: { Accept: 'application/json' } });

    return response.data.tools ?? [];
}

export async function saveAiTool({ conversationId, messageId, blockIndex }) {
    const response = await axios.post(
        route('ai.tools.store'),
        { conversation_id: conversationId, message_id: messageId, block_index: blockIndex },
        { headers: { Accept: 'application/json' } },
    );

    return response.data.tool;
}

export async function openAiTool(toolId) {
    const response = await axios.get(route('ai.tools.show', toolId), { headers: { Accept: 'application/json' } });

    return response.data.block;
}

export async function shareAiTool(toolId, visibility) {
    const response = await axios.post(route('ai.tools.share', toolId), { visibility }, { headers: { Accept: 'application/json' } });

    return response.data.tool;
}

export async function deleteAiTool(toolId) {
    await axios.delete(route('ai.tools.destroy', toolId), { headers: { Accept: 'application/json' } });
}

export async function setAiFlowActive(flowId, enabled) {
    const response = await axios.post(route('ai.automation.flows.activation', flowId), { enabled }, { headers: { Accept: 'application/json' } });

    return response.data;
}
