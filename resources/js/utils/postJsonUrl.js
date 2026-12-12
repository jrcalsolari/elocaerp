function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * @param {string} url
 * @param {Record<string, unknown>} [payload]
 */
export async function postJsonUrl(url, payload = {}) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify(payload),
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const activation = data.errors?.activation;
        const message =
            (typeof data.message === 'string' && data.message) ||
            (Array.isArray(activation) ? activation[0] : null) ||
            'Não foi possível concluir a operação.';

        throw new Error(message);
    }

    return data;
}