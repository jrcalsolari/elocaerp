import { TopList } from '@/Pages/Platform/Activation/Partials/Diagnostic/diagnosticChartHelpers';

export default function ActivationDiagnosticTabPartners({ items }) {
    return <TopList rows={items?.top?.partners ?? []} labelKey="label" valueKey="total" />;
}