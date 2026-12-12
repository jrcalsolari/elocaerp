/**
 * Abre URL externa somente se o host estiver na allowlist do tenant (config/construtor.php).
 */
export function construtorOpenUrl(url) {
    const allowed = window.__construtorAllowedHosts ?? [];

    try {
        const parsed = new URL(url, window.location.origin);
        const host = parsed.hostname;

        if (!allowed.includes(host)) {
            console.warn('Host externo não permitido:', host);

            return false;
        }

        window.open(parsed.toString(), '_blank', 'noopener,noreferrer');

        return true;
    } catch {
        return false;
    }
}
