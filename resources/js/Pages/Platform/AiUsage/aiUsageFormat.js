export function formatTokens(value) {
    return Number(value ?? 0).toLocaleString('pt-BR');
}

/** Custos pequenos (frações de centavo) aparecem com mais casas para não virarem "0,00". */
export function formatUsd(value) {
    if (value == null) {
        return '—';
    }

    const num = Number(value);

    return `US$ ${num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: num !== 0 && Math.abs(num) < 1 ? 6 : 2 })}`;
}

export function formatBrl(value) {
    if (value == null) {
        return '—';
    }

    const num = Number(value);

    return `R$ ${num.toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: num !== 0 && Math.abs(num) < 1 ? 4 : 2 })}`;
}
