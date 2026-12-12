export function formatActivationImportTimestamp(iso) {
    if (!iso) {
        return null;
    }

    try {
        const date = new Date(iso);

        if (Number.isNaN(date.getTime())) {
            return iso;
        }

        return new IntlDateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(date);
    } catch {
        return iso;
    }
}