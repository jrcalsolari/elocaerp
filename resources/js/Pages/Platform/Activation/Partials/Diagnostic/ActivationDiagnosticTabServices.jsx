import { DiagnosticColumnChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';
import { TopList } from '@/Pages/Platform/Activation/Partials/Diagnostic/diagnosticChartHelpers';

export default function ActivationDiagnosticTabServices({ items }) {
    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <DiagnosticColumnChart
                title="Serviços (NFSe)"
                subtitle="Valor por serviço/código"
                categories={items?.charts?.services?.categories}
                data={items?.charts?.services?.data}
                valueType="money"
            />
            <TopList rows={items?.services?.top ?? []} labelKey="label" valueKey="total" title="Top serviços" />
            <p className="text-xs text-slate-500 lg:col-span-2 dark:text-slate-400">
                Notas de serviço: {items?.services?.note_count ?? 0}
            </p>
        </div>
    );
}