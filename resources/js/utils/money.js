/**
 * Valor monetário no padrão pt-BR com prefixo BRL (R$ 1.050,00).
 * Passe `{ prefix: false }` quando o símbolo já estiver no layout.
 */
export function formatMoney(value, { prefix = true } = {}) {
    if (value == null || value === '') {
        return '—';
    }

    const num = Number(value);

    if (Number.isNaN(num)) {
        return '—';
    }

    const formatted = num.toLocaleString('pt-BR', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    return prefix ? `R$ ${formatted}` : formatted;
}
