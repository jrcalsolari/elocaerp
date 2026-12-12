function filenameFromDisposition(header) {
    const match = /filename="([^"]+)"/.exec(header || '');

    return match?.[1] || 'exportacao';
}

/**
 * Baixa a exportação. Se o arquivo passar de 6 MB, a resposta é JSON com a URL temporária do S3.
 *
 * @param {string} href
 * @param {Event} [event]
 */
export async function openExport(href, event) {
    event?.preventDefault();

    const response = await fetch(href, {
        headers: {
            Accept: 'application/json, application/octet-stream;q=0.9',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    const type = response.headers.get('content-type') || '';

    if (type.includes('application/json')) {
        const data = await response.json().catch(() => ({}));

        if (data.url) {
            window.location.assign(data.url);

            return;
        }

        throw new Error(data.message || 'Não foi possível exportar.');
    }

    const blob = await response.blob();
    const objectUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = objectUrl;
    link.download = filenameFromDisposition(response.headers.get('content-disposition'));
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(objectUrl);
}
