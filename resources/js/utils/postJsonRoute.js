function xsrfToken() {
    const match = document.cookie.match(/XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

export async function postJsonRoute(routeName, payload = {}) {
    const response = await fetch(route(routeName), {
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
        const message = data.message ?? data.errors?.quota?.[0] ?? 'Não foi possível concluir a operação.';
        throw new Error(message);
    }

    return data;
}
