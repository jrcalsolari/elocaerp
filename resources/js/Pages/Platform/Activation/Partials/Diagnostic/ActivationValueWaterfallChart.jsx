import { DiagnosticCompositionChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';

export default function ActivationValueWaterfallChart({ categories = [], data = [], title = 'Composição de valores' }) {
    return (
        <DiagnosticCompositionChart
            categories={categories}
            data={data}
            title={title}
            subtitle="Frete, seguro, descontos e outros (como no XML)"
        />
    );
}