import { IGNORE_COLUMN } from '@/utils/csvImport';

export default function CsvColumnMapper({
    schemaFields = [],
    sourceColumns = [],
    columnMap = {},
    onChange,
    previewRows = [],
}) {
    const updateMapping = (fieldKey, sourceColumn) => {
        onChange?.({
            ...columnMap,
            [fieldKey]: sourceColumn,
        });
    };

    const mappedPreview = previewRows.map((row) => {
        const mapped = {};
        schemaFields.forEach((field) => {
            const source = columnMap[field.key];
            if (! source || source === IGNORE_COLUMN) {
                mapped[field.key] = '—';
                return;
            }

            const index = sourceColumns.indexOf(source);
            mapped[field.key] = index >= 0 ? (row[index] ?? '—') : '—';
        });

        return mapped;
    });

    return (
        <div className="space-y-4">
            <div>
                <h3 className="text-sm font-medium text-gray-900 dark:text-gray-100">
                    Mapeamento de colunas
                </h3>
                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                    Associe cada campo do sistema a uma coluna da planilha.
                </p>
            </div>

            <div className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    <thead className="bg-gray-50 dark:bg-gray-800/60">
                        <tr>
                            <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">
                                Campo no Gestão Hub
                            </th>
                            <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">
                                Coluna da planilha
                            </th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                        {schemaFields.map((field) => (
                            <tr key={field.key}>
                                <td className="px-3 py-2 align-middle">
                                    <span className="font-medium text-gray-800 dark:text-gray-100">
                                        {field.label}
                                    </span>
                                    {field.required && (
                                        <span className="ms-1 text-red-500" title="Obrigatório">*</span>
                                    )}
                                </td>
                                <td className="px-3 py-2 align-middle">
                                    <select
                                        value={columnMap[field.key] ?? IGNORE_COLUMN}
                                        onChange={(event) => updateMapping(field.key, event.target.value)}
                                        className="w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                                    >
                                        <option value={IGNORE_COLUMN}>— Ignorar —</option>
                                        {sourceColumns.map((column) => (
                                            <option key={column} value={column}>
                                                {column}
                                            </option>
                                        ))}
                                    </select>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {mappedPreview.length > 0 && (
                <div>
                    <h4 className="mb-2 text-sm font-medium text-gray-900 dark:text-gray-100">
                        Prévia (primeiras linhas)
                    </h4>
                    <div className="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                        <table className="min-w-full divide-y divide-gray-200 text-xs dark:divide-gray-700">
                            <thead className="bg-gray-50 dark:bg-gray-800/60">
                                <tr>
                                    {schemaFields.map((field) => (
                                        <th
                                            key={field.key}
                                            className="whitespace-nowrap px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300"
                                        >
                                            {field.label}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                                {mappedPreview.map((row, rowIndex) => (
                                    <tr key={rowIndex}>
                                        {schemaFields.map((field) => (
                                            <td
                                                key={field.key}
                                                className="whitespace-nowrap px-3 py-2 text-gray-700 dark:text-gray-200"
                                            >
                                                {row[field.key]}
                                            </td>
                                        ))}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            )}
        </div>
    );
}
