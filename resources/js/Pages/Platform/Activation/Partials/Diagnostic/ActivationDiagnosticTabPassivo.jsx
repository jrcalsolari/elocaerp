import { DiagnosticSeverityChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';
import { formatMoney } from '@/utils/money';

export default function ActivationDiagnosticTabPassivo({ passivo, diagnosticDashboard }) {
    return (
        <div className="space-y-3">
            <DiagnosticSeverityChart
                title="Achados por severidade"
                categories={passivo?.charts?.severity?.categories}
                data={passivo?.charts?.severity?.data}
            />
            <p className="rounded-xl border border-slate-200/80 bg-slate-50/80 px-3 py-2 text-sm text-slate-700 dark:border-slate-800 dark:bg-slate-900/50 dark:text-slate-200">
                ICMS no XML: {formatMoney(diagnosticDashboard?.icms?.xml)} · Simulado:{' '}
                {formatMoney(diagnosticDashboard?.icms?.simulated)} · Diferença: {formatMoney(diagnosticDashboard?.icms?.delta)}
            </p>
            {passivo?.agent_summary && (
                <p className="rounded-xl border border-slate-200/80 bg-white px-3 py-2 text-sm dark:border-slate-800 dark:bg-slate-900/40">
                    {passivo.agent_summary}
                </p>
            )}
        </div>
    );
}