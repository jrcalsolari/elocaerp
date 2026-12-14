/**
 * Pluralização pt-BR com palavra inteira (evita quebra "registro s" no layout).
 */
export function pluralizePt(count, singular, plural = `${singular}s`) {
    const word = Number(count) === 1 ? singular : plural;

    return `${count} ${word}`;
}

/**
 * Singular de um plural pt-BR comum (QA2-X-010: "locações" → "locação", não "locaçõe").
 * Cobre -ões/-ães → -ão, -ens → -em, -ais → -al, -eis → -el, -res/-zes → -r/-z; o resto perde o "s".
 */
export function singularizePt(plural) {
    const word = String(plural ?? '');
    const rules = [
        [/ões$/, 'ão'],
        [/ães$/, 'ão'],
        [/ens$/, 'em'],
        [/ais$/, 'al'],
        [/éis$/, 'el'],
        [/([rz])es$/, '$1'],
        [/s$/, ''],
    ];

    for (const [pattern, replacement] of rules) {
        if (pattern.test(word)) {
            return word.replace(pattern, replacement);
        }
    }

    return word;
}
