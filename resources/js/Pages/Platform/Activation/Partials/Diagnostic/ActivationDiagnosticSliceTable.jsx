import DataTable from '@/Components/DataTable';
import TextInput from '@/Components/TextInput';

export default function ActivationDiagnosticSliceTable({
    diagnosticSlice,
    diagnosticFilters,
    columns,
    onSliceChange,
    extraChips = [],
}) {
    return (
        <div className="space-y-2">
            {extraChips.length > 0 && (
                <div className="flex flex-wrap gap-2">
                    {extraChips.map((chip) => (
                        <button
                            key={chip.id}
                            type="button"
                            className={`rounded-full border px-2.5 py-1 text-xs ${
                                diagnosticFilters?.slice === chip.id
                                    ? 'border-indigo-400 bg-indigo-50 text-indigo-900'
                                    : 'border-gray-200 text-gray-600'
                            }`}
                            onClick={() => onSliceChange?.({ slice: chip.id, page: 1 })}
                        >
                            {chip.label}
                        </button>
                    ))}
                </div>
            )}
            {onSliceChange && (
                <TextInput
                    className="max-w-xs"
                    placeholder="Buscar…"
                    defaultValue={diagnosticFilters?.search ?? ''}
                    onBlur={(e) =>
                        onSliceChange?.({
                            search: e.target.value,
                            slice: diagnosticFilters?.slice,
                            page: 1,
                        })
                    }
                />
            )}
            <DataTable
                columns={columns}
                paginator={diagnosticSlice}
                scrollBody
                pageQueryKey="diagnostic_page"
                onPageChange={(page) => onSliceChange?.({ page, slice: diagnosticFilters?.slice })}
            />
        </div>
    );
}