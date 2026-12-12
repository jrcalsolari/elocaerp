export default function ListTableSkeleton({
    columns = [],
    rows = 6,
    selectable = false,
}) {
    const visibleColumns = columns.length > 0 ? columns : [{ key: 'placeholder' }];

    return (
        <tbody aria-hidden="true" className="divide-y divide-gray-200 dark:divide-gray-700">
            {Array.from({ length: rows }).map((_, rowIndex) => (
                <tr key={rowIndex} className="animate-pulse">
                    {selectable && (
                        <td className="px-4 py-3">
                            <div className="h-4 w-4 rounded bg-gray-200 dark:bg-gray-700" />
                        </td>
                    )}
                    {visibleColumns.map((column, columnIndex) => (
                        <td
                            key={column.key ?? columnIndex}
                            className={`px-4 py-3 ${
                                columnIndex === 0
                                    ? `max-md:sticky max-md:z-10 max-md:bg-white dark:max-md:bg-gray-900 ${selectable ? 'max-md:left-10' : 'max-md:left-0'}`
                                    : ''
                            }`}
                        >
                            <div className={`h-4 rounded bg-gray-200 dark:bg-gray-700 ${columnIndex === 0 ? 'w-3/5' : 'w-2/5'}`} />
                        </td>
                    ))}
                </tr>
            ))}
        </tbody>
    );
}
