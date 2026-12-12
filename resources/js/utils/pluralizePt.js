/**
 * Pluralização pt-BR com palavra inteira (evita quebra "registro s" no layout).
 */
export function pluralizePt(count, singular, plural = `${singular}s`) {
    const word = Number(count) === 1 ? singular : plural;

    return `${count} ${word}`;
}
