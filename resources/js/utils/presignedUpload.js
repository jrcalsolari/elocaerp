function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * Envia o arquivo direto ao bucket temporário. O backend só recebe a chave.
 *
 * @param {File} file
 * @returns {Promise<{ key: string, name: string, mime: string, size: number }>}
 */
export async function presignUpload(file) {
    const response = await fetch(route('storage.temporary-uploads.store'), {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            filename: file.name,
            content_type: file.type || 'application/octet-stream',
            bytes: file.size,
        }),
    });

    const data = await response.json().catch(() => ({}));

    if (! response.ok) {
        throw new Error(data.message || 'Não foi possível preparar o envio.');
    }

    const headers = {};

    Object.entries(data.headers ?? {}).forEach(([name, value]) => {
        if (['host', 'content-length', 'authorization'].includes(name.toLowerCase())) {
            return;
        }

        headers[name] = Array.isArray(value) ? value[0] : value;
    });

    const put = await fetch(data.url, {
        method: 'PUT',
        headers,
        body: file,
    });

    if (! put.ok) {
        throw new Error('Não foi possível enviar o arquivo ao armazenamento.');
    }

    return {
        key: data.key,
        name: file.name,
        mime: file.type || 'application/octet-stream',
        size: file.size,
    };
}
