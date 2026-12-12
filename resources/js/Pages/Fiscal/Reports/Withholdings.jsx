import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { Head } from '@inertiajs/react';

export default function Withholdings({ report, filters }) {
    const lines = report?.lines ?? [];
    const period = [
        filters?.from ? `de ${formatDate(filters.from)}` : null,
        filters?.until ? `até ${formatDate(filters.until)}` : null,
    ].filter(Boolean).join(' ');

    return (
        <>
            <Head title="Retenções" />
            <AppShell>
                <div className="space-y-4">
                    <div>
                        <h1 className="text-base font-semibold text-gray-900 dark:text-gray-100">
                            Relatório de retenções
                        </h1>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            IN 1234, PCR e ISS na fonte — valores líquidos dos títulos.
                        </p>
                    </div>
                    <p className="text-sm text-gray-600 dark:text-gray-300">
                        Total retido: {formatMoney(report?.total_withheld ?? 0)}
                        {period ? ` · ${period}` : ''}
                    </p>
                    <div className="overflow-x-auto rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
                        <table className="min-w-full text-sm">
                            <thead className="bg-gray-50 text-left dark:bg-gray-800">
                                <tr>
                                    <th className="px-3 py-2">Fatura</th>
                                    <th className="px-3 py-2">Parceiro</th>
                                    <th className="px-3 py-2">Código</th>
                                    <th className="px-3 py-2">Base</th>
                                    <th className="px-3 py-2">Retido</th>
                                </tr>
                            </thead>
                            <tbody>
                                {lines.length === 0 && (
                                    <tr>
                                        <td className="px-3 py-4 text-gray-500" colSpan={5}>
                                            {period ? 'Nenhuma retenção no período.' : 'Nenhuma retenção registrada.'}
                                        </td>
                                    </tr>
                                )}
                                {lines.map((line, index) => (
                                    <tr key={`${line.fiscal_document_id}-${index}`} className="border-t border-gray-100 dark:border-gray-800">
                                        <td className="px-3 py-2">{line.invoice_number}</td>
                                        <td className="px-3 py-2">{line.partner}</td>
                                        <td className="px-3 py-2">{line.revenue_code}</td>
                                        <td className="px-3 py-2 tabular-nums">{formatMoney(line.base)}</td>
                                        <td className="px-3 py-2 tabular-nums">{formatMoney(line.amount)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
                <SpecListAssistant
                    route="fiscal.reports.withholdings"
                    entityType="fiscal_document"
                    title="Assistente de retenções"
                    subtitle="Retenções e valores líquidos das notas"
                    suggestions={['Total retido nas notas autorizadas deste mês', 'Quais clientes mais retêm impostos?', 'Notas com retenção e valor líquido do trimestre']}
                    emptyHint="Pergunte sobre retenções por período, cliente ou tipo de nota; os totais vêm somados pelo sistema."
                />
            </AppShell>
        </>
    );
}
