function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

/**
 * POST multipart sem Inertia — confiável para lotes grandes (Implanter Agent, importações).
 *
 * @param {string} url
 * @param {FormData} formData
 * @returns {Promise<Record<string, unknown>>}
 */
export async function postFormDataToUrl(url, formData) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
        body: formData,
    });

    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        let fromErrors = null;

        if (typeof data.errors === 'object' && data.errors !== null) {
            const lines = Object.values(data.errors).flat().filter(Boolean);

            if (lines.length > 0) {
                fromErrors = lines.slice(0, 5).join(' ');
                if (lines.length > 5) {
                    fromErrors += ` (e mais ${lines.length - 5} erro(s))`;
                }
            }
        }

        const message =
            fromErrors ?? data.message ?? 'Não foi possível concluir o envio. Tente novamente.';

        throw new Error(String(message));
    }

    return data;
}

/**
 * @param {string} url
 * @param {Record<string, unknown>} body
 * @returns {Promise<Record<string, unknown>>}
 */
export async function postJsonToUrl(url, body) {
    const response = await fetch(url, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(xsrfToken() ? { 'X-XSRF-TOKEN': xsrfToken() } : {}),
        },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });

    const data = await response.json().catch(() => ({}));

    if (! response.ok) {
        throw new Error(String(data.message || 'Não foi possível concluir o envio. Tente novamente.'));
    }

    return data;
}