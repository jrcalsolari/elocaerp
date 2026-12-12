/**
 * Acessa relação Eloquent no frontend (aceita camelCase ou snake_case do Inertia).
 */
export function relation(record, name) {
    if (!record) {
        return undefined;
    }

    const snake = name.replace(/([A-Z])/g, '_$1').toLowerCase().replace(/^_/, '');

    return record[name] ?? record[snake];
}
