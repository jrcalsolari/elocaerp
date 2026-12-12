import { DiagnosticDonutChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';
import { PAYMENT_LABELS } from '@/Pages/Platform/Activation/Partials/Diagnostic/diagnosticChartHelpers';

export default function ActivationDiagnosticTabPayments({ items }) {
    const payments = items?.top?.payment_methods ?? [];

    return (
        <DiagnosticDonutChart
            title="Formas de pagamento"
            subtitle="Valor pago por tPag no XML"
            categories={payments.map((row) => PAYMENT_LABELS[row.key] ?? row.key)}
            data={payments.map((row) => parseFloat(row.total))}
            valueType="money"
        />
    );
}