export function formatNcmCode(code) {
    const digits = String(code ?? '').replace(/\D/g, '');

    if (digits.length !== 8) {
        return code ?? '';
    }

    return `${digits.slice(0, 4)}.${digits.slice(4, 6)}.${digits.slice(6, 8)}`;
}

export function normalizeNcmCode(code) {
    const digits = String(code ?? '').replace(/\D/g, '');

    return digits.length === 8 ? digits : '';
}
