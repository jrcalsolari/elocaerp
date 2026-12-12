const FIELDS = [
    { key: 'name', label: 'Nome' },
    { key: 'document', label: 'Documento' },
    { key: 'unit', label: 'Unidade' },
    { key: 'ncm', label: 'NCM' },
];

export default function ActivationProposalDiff({ payload, snapshot }) {
    if (!snapshot) {
        return null;
    }

    const rows = FIELDS.filter((field) => payload?.[field.key] !== undefined || snapshot?.[field.key] !== undefined)
        .map((field) => ({
            ...field,
            before: snapshot[field.key] ?? '—',
            after: payload[field.key] ?? '—',
            changed: (snapshot[field.key] ?? '') !== (payload[field.key] ?? ''),
        }))
        .filter((row) => row.changed);

    if (rows.length === 0) {
        return null;
    }

    return (
        <table className="mt-2 w-full text-xs">
            <thead>
                <tr className="text-left text-gray-500">
                    <th className="pr-2">Campo</th>
                    <th className="pr-2">Antes</th>
                    <th>Depois</th>
                </tr>
            </thead>
            <tbody>
                {rows.map((row) => (
                    <tr key={row.key} className="border-t border-gray-100 dark:border-gray-800">
                        <td className="py-1 pr-2 font-medium">{row.label}</td>
                        <td className="py-1 pr-2 text-gray-600">{row.before}</td>
                        <td className="py-1 text-indigo-700 dark:text-indigo-300">{row.after}</td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}