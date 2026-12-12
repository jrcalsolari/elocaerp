import { DiagnosticBarChart } from '@/Pages/Platform/Activation/Partials/Diagnostic/ActivationDiagnosticCharts';
import { TopList } from '@/Pages/Platform/Activation/Partials/Diagnostic/diagnosticChartHelpers';
import { formatMoney } from '@/utils/money';

export default function ActivationDiagnosticTabProducts({ items }) {
    const hasProducts = (items?.top?.products ?? []).length > 0;
    const inconsistencies = items?.inconsistencies ?? [];

    return (
        <div className="grid gap-4 lg:grid-cols-2">
            <p className="text-xs text-slate-600 lg:col-span-2 dark:text-slate-300">
                {items?.product_count ?? 0} produtos distintos nas linhas dos XML. GTIN genérico (SEM GTIN) não junta
                itens diferentes. Nada aqui vem do cadastro do ERP.
            </p>
            {inconsistencies.length > 0 && (
                <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950 lg:col-span-2 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                    <p className="font-medium">
                        {inconsistencies.length} inconsistência(s) no próprio XML: o mesmo item saiu com NCM ou CST de
                        ICMS diferente.
                    </p>
                    <ul className="mt-2 max-h-40 space-y-1 overflow-y-auto">
                        {inconsistencies.slice(0, 20).map((row) => (
                            <li key={`${row.key}-${row.kind}`}>
                                {row.label}: {row.kind === 'ncm' ? 'NCM' : 'CST ICMS'} {row.values.join(' · ')}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
            {!hasProducts ? (
                <p className="text-sm text-amber-700 lg:col-span-2 dark:text-amber-300">
                    Nenhuma linha de produto agregada ainda. Confirme notas em sucesso na coleta e use Reprocessar
                    diagnóstico se o lote for antigo.
                </p>
            ) : null}
            <DiagnosticBarChart
                title="CFOP por valor"
                subtitle="Top CFOPs nas linhas do XML"
                categories={items?.charts?.cfop?.categories}
                data={items?.charts?.cfop?.data}
                valueType="money"
            />
            <TopList rows={items?.top?.products ?? []} labelKey="label" valueKey="total" title="Top produtos" />
            <p className="text-xs text-slate-500 lg:col-span-2 dark:text-slate-400">
                ICMS linha: {formatMoney(items?.item_taxes_emission?.icms)} · PIS: {formatMoney(items?.item_taxes_emission?.pis)} ·
                COFINS: {formatMoney(items?.item_taxes_emission?.cofins)}
            </p>
        </div>
    );
}