import { labelRegime } from '@/Pages/Platform/Activation/activationDiagnosticLabels';
import { DiagnosticColumnChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';

function dominantRegimeLabel(regimeSummary) {
    if (!regimeSummary || typeof regimeSummary !== 'object') {
        return '—';
    }

    const sorted = Object.entries(regimeSummary).sort((a, b) => b[1] - a[1]);

    return labelRegime(sorted[0]?.[0]);
}

export default function ActivationDiagnosticTabIntelligence({ strategic, company, narrative }) {
    return (
        <div className="space-y-3 text-sm text-slate-700 dark:text-slate-200">
            <DiagnosticColumnChart
                title="Valor por mês"
                subtitle="Série do período importado"
                categories={strategic?.calendar?.chart?.categories}
                data={strategic?.calendar?.chart?.data}
                valueType="money"
                color="#0ea5e9"
                colorByPoint={false}
            />
            {company?.conflicts?.length > 0 && (
                <ul className="list-inside list-disc text-amber-800 dark:text-amber-200">
                    {company.conflicts.map((c) => (
                        <li key={`${c.document}-${c.observed}`}>
                            {c.branch_name}: regime no XML ({labelRegime(c.observed)}) × cadastro ({labelRegime(c.declared)})
                        </li>
                    ))}
                </ul>
            )}
            <div className="rounded-2xl border border-slate-200/80 bg-white p-3 dark:border-slate-800 dark:bg-slate-900/40">
                <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Perfil da empresa (no lote)</p>
                <p className="mt-1">
                    Regime dominante: {dominantRegimeLabel(company?.regime_summary)} · Varejo forte:{' '}
                    {company?.indicators?.strong_retail ? 'Sim' : 'Não'}
                </p>
            </div>
            <p className="leading-relaxed">{narrative?.text ?? strategic?.narrative_hint}</p>
        </div>
    );
}