import { TopList } from '@/Pages/Platform/Activation/Partials/Diagnostic/diagnosticChartHelpers';
import { formatMoney } from '@/utils/money';

export default function ActivationDiagnosticTabTransport({ logistics, items }) {
    return (
        <div className="space-y-2 text-sm">
            <p>CT-e no lote: {logistics?.cte?.notes ?? items?.transport?.cte_notes ?? 0}</p>
            <p>Valor CT-e: {formatMoney(logistics?.cte?.total ?? '0')}</p>
            <TopList rows={logistics?.top_carriers ?? []} labelKey="label" valueKey="freight" title="Transportadoras (frete NF-e)" />
        </div>
    );
}