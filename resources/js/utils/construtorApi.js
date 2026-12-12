import axios from 'axios';

function serverMessage(error) {
    const data = error?.response?.data;
    const message = data?.assistantMessage
        ?? data?.message
        ?? (Array.isArray(data?.errors) ? data.errors[0] : null);

    return typeof message === 'string' && message.trim() !== '' ? message : null;
}

/**
 * Envia um pedido ao Construtor. Com `action: 'build'` constrói o plano pendente;
 * `selectedElement` diz ao agente qual parte do preview o pedido se refere.
 * Na Lambda a resposta volta `{ queued: true, run_id }` e o resultado chega por broadcast.
 */
export async function sendChatMessage(pageId, message, referenceImage = null, { action = null, selectedElement = null } = {}) {
    const hasImage = referenceImage instanceof File;
    let payload = { message, action, selected_element: selectedElement };

    if (hasImage) {
        payload = new FormData();
        payload.append('message', message);
        payload.append('reference_image', referenceImage);

        if (action) {
            payload.append('action', action);
        }

        Object.entries(selectedElement ?? {}).forEach(([key, value]) => {
            if (value !== null && value !== undefined) {
                payload.append(`selected_element[${key}]`, value);
            }
        });
    }

    try {
        const response = await axios.post(route('construtor.studio.chat', pageId), payload, hasImage
            ? { headers: { 'Content-Type': 'multipart/form-data' } }
            : undefined);

        return response.data;
    } catch (error) {
        const message = serverMessage(error);

        if (message) {
            throw new Error(message);
        }

        throw error;
    }
}

export async function cancelRun(pageId, runId) {
    await axios.post(route('construtor.studio.cancel', pageId), { run_id: runId });
}

export function reportPreviewError(pageId, { kind = 'runtime', message, detail = null }) {
    if (!pageId || !message) {
        return;
    }

    axios.post(route('construtor.studio.preview-errors', pageId), {
        kind,
        message: String(message).slice(0, 2000),
        detail: detail ? String(detail).slice(0, 5000) : null,
    }).catch(() => {});
}

export async function fetchVersionFiles(pageId, versionId) {
    const response = await axios.get(route('construtor.studio.version-files', [pageId, versionId]));

    return response.data;
}

export async function restoreVersion(pageId, versionId) {
    const response = await axios.post(
        route('construtor.studio.restore', pageId),
        { version_id: versionId },
        { headers: { Accept: 'application/json' } },
    );

    return response.data;
}

export async function fetchVersions(pageId) {
    const response = await axios.get(route('construtor.studio.versions', pageId));

    return response.data?.versions ?? [];
}

export async function fetchRunStatus(pageId, runId) {
    const response = await axios.get(route('construtor.studio.run-status', [pageId, runId]));

    return response.data ?? {};
}
