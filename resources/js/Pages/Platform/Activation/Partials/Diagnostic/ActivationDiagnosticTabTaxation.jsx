import ActivationDiagnosticSliceTable from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticSliceTable';

export default function ActivationDiagnosticTabTaxation({
    diagnosticSlice,
    diagnosticFilters,
    sliceColumns,
    onSliceChange,
}) {
    return (
        <ActivationDiagnosticSliceTable
            diagnosticSlice={diagnosticSlice}
            diagnosticFilters={{ ...diagnosticFilters, slice: diagnosticFilters?.slice ?? 'tax_matrix' }}
            columns={sliceColumns}
            onSliceChange={onSliceChange}
            extraChips={[
                { id: 'tax_matrix', label: 'Matriz' },
                { id: 'ncm', label: 'NCM' },
                { id: 'products', label: 'Produtos' },
            ]}
        />
    );
}