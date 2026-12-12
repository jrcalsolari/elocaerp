import {
    labelCommercialClass,
    labelDocumentKind,
    translateCategoryList,
} from '@/Pages/Platform/Activation/activationDiagnosticLabels';
import ActivationDiagnosticSliceTable from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticSliceTable';
import { DiagnosticColumnChart, DiagnosticDonutChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';
import ActivationValueWaterfallChart from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationValueWaterfallChart';
import { formatMoney } from '@/utils/money';
import { useMemo } from 'react';

export default function ActivationDiagnosticTabNfs({
    emission,
    wfCategories,
    wfData,
    diagnosticSlice,
    diagnosticFilters,
    sliceColumns,
    onSliceChange,
}) {
    const intrinsicPct = ((Number(emission?.intrinsic_finding_share ?? 0) || 0) * 100).toFixed(1);
    const simulatedPct = ((Number(emission?.simulated_divergence_share ?? 0) || 0) * 100).toFixed(1);
    const entradaSaida = emission?.charts?.entrada_saida;

    const kindCategories = useMemo(
        () => translateCategoryList(emission?.charts?.by_kind?.categories, labelDocumentKind),
        [emission?.charts?.by_kind?.categories],
    );
    const classCategories = useMemo(
        () => translateCategoryList(emission?.charts?.by_commercial_class?.categories, labelCommercialClass),
        [emission?.charts?.by_commercial_class?.categories],
    );

    return (
        <div className="space-y-4">
            <p className="text-xs text-slate-500 dark:text-slate-400">
                Achado intrínseco no XML: {intrinsicPct}% · Divergência simulada (motor): {simulatedPct}%
                {emission?.total_value ? ` · Valor no lote: ${formatMoney(emission.total_value)}` : ''}
            </p>
            <div className="grid gap-4 lg:grid-cols-2">
                <DiagnosticDonutChart
                    title="Por tipo de documento"
                    subtitle="Valor das notas no XML"
                    categories={kindCategories}
                    data={emission?.charts?.by_kind?.data}
                    valueType="money"
                />
                <DiagnosticColumnChart
                    title="Operação comercial"
                    subtitle="Valor por tpNF, modelo e CFOP do XML"
                    categories={classCategories}
                    data={emission?.charts?.by_commercial_class?.data}
                    valueType="money"
                />
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                <DiagnosticColumnChart
                    title="Entrada × saída"
                    subtitle="Valor total das NF-e (tpNF)"
                    categories={entradaSaida?.categories}
                    data={entradaSaida?.data}
                    valueType="money"
                    colorByPoint
                />
                <DiagnosticColumnChart
                    title="Série por mês"
                    subtitle="Valor das notas no XML"
                    categories={emission?.charts?.by_month?.categories}
                    data={emission?.charts?.by_month?.data}
                    valueType="money"
                    color="#818cf8"
                    colorByPoint={false}
                />
            </div>
            <ActivationValueWaterfallChart categories={wfCategories} data={wfData} title="Composição média (lote)" />
            <ActivationDiagnosticSliceTable
                diagnosticSlice={diagnosticSlice}
                diagnosticFilters={{ ...diagnosticFilters, slice: 'nfs' }}
                columns={sliceColumns}
                onSliceChange={onSliceChange}
            />
        </div>
    );
}