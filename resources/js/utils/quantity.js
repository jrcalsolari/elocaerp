export function formatQty(value) {
    if (value == null || value === '') {
        return '—';
    }

    const number = Number(value);

    if (Number.isNaN(number)) {
        return '—';
    }

    if (Number.isInteger(number) || Math.abs(number - Math.round(number)) < 1e-9) {
        return String(Math.round(number));
    }

    return number.toLocaleString('pt-BR', { maximumFractionDigits: 2 });
}
