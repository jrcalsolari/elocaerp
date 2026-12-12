import ActivationValueWaterfallChart from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationValueWaterfallChart';
import { DiagnosticColumnChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';

export default function ActivationDiagnosticTabLogistics({ logistics, wfCategories, wfData }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <DiagnosticColumnChart
                title="Frete por modalidade"
                subtitle="Soma de vFrete por modFrete"
                categories={logistics?.charts?.frete_mode?.categories}
                data={logistics?.charts?.frete_mode?.data}
                valueType="money"
            />
            <ActivationValueWaterfallChart categories={wfCategories} data={wfData} title="Composição logística" />
            <p className="text-xs text-slate-500 lg:col-span-2 dark:text-slate-400">
                Notas com frete: {logistics?.notes_with_freight ?? 0} · Participação frete/vNF:{' '}
                {((Number(logistics?.freight_share_of_nf ?? 0) || 0) * 100).toFixed(1)}%
            </p>
        </div>
    );
}