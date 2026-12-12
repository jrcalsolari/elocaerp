import FormSection from '@/Components/FormSection';
import { ActivationDiagnosisSpecialistDetail } from '@/Pages/Platform/Activation/Partials/ActivationDiagnosisSpecialists';
import ActivationDiagnosticDashboard from '@/Pages/Platform/Activation/Partials/ActivationDiagnosticDashboard';
import { labelPostCollectionStatus, labelTaxDirection } from '@/Pages/Platform/Activation/activationDiagnosticLabels';
import { formatMoney } from '@/utils/money';

export default function ActivationDiagnosticsTab({
    fiscalAnalysisReport,
    fiscalGate = null,
    diagnosticDashboard = null,
    diagnosticSlice = null,
    diagnosticFilters = null,
    onDiagnosticSliceChange,
    specialistSelection = null,
}) {
    const specialistReviews = fiscalAnalysisReport?.specialist_reviews ?? null;
    const hasSpecialists = (specialistReviews?.specialists?.length ?? 0) > 0;
    const hasHub = Boolean(diagnosticDashboard?.emission_dashboard);

    return (
        <div className="space-y-4">
            {hasSpecialists && specialistSelection && (
                <ActivationDiagnosisSpecialistDetail
                    specialists={specialistSelection.specialists}
                    selectedKey={specialistSelection.selectedKey}
                />
            )}

            {hasHub && (
                <FormSection
                    title="Ver valores do lote"
                    icon="chart-column"
                    tone="slate"
                    defaultOpen={false}
                    collapsible
                    description="Gráficos de emissão, produtos e logística (somente leitura do XML)."
                >
                    <ActivationDiagnosticDashboard
                        diagnosticDashboard={diagnosticDashboard}
                        diagnosticSlice={diagnosticSlice}
                        diagnosticFilters={diagnosticFilters}
                        fiscalAnalysisReport={fiscalAnalysisReport}
                        onSliceChange={onDiagnosticSliceChange}
                    />
                </FormSection>
            )}

            {!hasHub && diagnosticDashboard?.icms && (
                <LegacyIcmsSummary diagnosticDashboard={diagnosticDashboard} />
            )}

            {!hasHub &&
                (diagnosticDashboard?.ncm_summary || (diagnosticDashboard?.tax_matrix_sample?.length ?? 0) > 0) && (
                <FormSection title="Amostra NCM e matriz" icon="table-cells" tone="slate" defaultOpen={false}>
                    {diagnosticDashboard.ncm_summary && (
                        <p className="text-sm text-slate-700 dark:text-slate-200">
                            {diagnosticDashboard.ncm_summary.proposals ?? 0} proposta(s) de NCM ·{' '}
                            {diagnosticDashboard.ncm_summary.codes_checked ?? 0} código(s) verificados
                        </p>
                    )}
                    {(diagnosticDashboard.tax_matrix_sample?.length ?? 0) > 0 && (
                        <ul className="mt-2 max-h-40 space-y-1 overflow-y-auto text-sm text-slate-700 dark:text-slate-200">
                            {diagnosticDashboard.tax_matrix_sample.map((row) => (
                                <li
                                    key={`${row.product_key}-${row.cfop}-${row.ncm}`}
                                    className="rounded-md border border-slate-100 px-2 py-1 dark:border-slate-800"
                                >
                                    {row.product_label || row.product_key} · CFOP {row.cfop || '—'} · NCM {row.ncm || '—'} ·{' '}
                                    {labelTaxDirection(row.direction)}
                                </li>
                            ))}
                        </ul>
                    )}
                </FormSection>
            )}
        </div>
    );
}

function LegacyIcmsSummary({ diagnosticDashboard }) {
    return (
        <div className="grid gap-3 rounded-lg border border-slate-200 bg-slate-50/80 p-3 sm:grid-cols-3 dark:border-slate-800 dark:bg-slate-900/40">
            <MiniMoneyKpi label="ICMS no XML" value={diagnosticDashboard.icms.xml} />
            <MiniMoneyKpi label="ICMS simulado" value={diagnosticDashboard.icms.simulated} />
            <MiniMoneyKpi label="Diferença" value={diagnosticDashboard.icms.delta} />
            <p className="sm:col-span-3 text-xs text-slate-500">
                {diagnosticDashboard.note_count} nota(s) · Pós-coleta:{' '}
                {labelPostCollectionStatus(diagnosticDashboard.post_collection_status)}
            </p>
        </div>
    );
}

function MiniMoneyKpi({ label, value }) {
    return (
        <div>
            <p className="text-xs text-slate-500">{label}</p>
            <p className="text-lg font-semibold tabular-nums text-slate-900 dark:text-slate-100">{formatMoney(value)}</p>
        </div>
    );
}