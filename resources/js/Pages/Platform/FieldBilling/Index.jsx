import { useConfirm } from '@/Components/ConfirmDialog';
import AppShell from '@/Layouts/AppShell';
import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';
import { Head, router } from '@inertiajs/react';

export default function Index({ month, unitPrice, entries = [], totals = {} }) {
    const confirm = useConfirm();

    const issueTitle = async (entry) => {
        const ok = await confirm({
            title: 'Gerar conta a receber',
            message: `Criar título no tenant ${entry.tenant_name} (${formatMoney(entry.total_amount)})?`,
        });
        if (!ok) {
            return;
        }
        router.post(route('platform.field-billing.issue-financial-title', entry.id), {}, { preserveScroll: true });
    };

    const issueNfse = async (entry) => {
        const ok = await confirm({
            title: 'Gerar NFS-e',
            message: `Criar rascunho NFS-e no tenant ${entry.tenant_name}?`,
        });
        if (!ok) {
            return;
        }
        router.post(route('platform.field-billing.issue-nfse', entry.id), {}, { preserveScroll: true });
    };

    const processFull = async (entry) => {
        const ok = await confirm({
            title: 'Fluxo completo',
            message: `Gerar título + NFS-e (rascunho) para ${entry.tenant_name}?`,
        });
        if (!ok) {
            return;
        }
        router.post(route('platform.field-billing.process-full', entry.id), {}, { preserveScroll: true });
    };

    const emitNfse = async (entry) => {
        const ok = await confirm({
            title: 'Emitir NFS-e',
            message: `Transmitir NFS-e no tenant ${entry.tenant_name}? Requer parametrização fiscal.`,
        });
        if (!ok) {
            return;
        }
        router.post(route('platform.field-billing.emit-nfse', entry.id), {}, { preserveScroll: true });
    };

    const submitMonth = (event) => {
        event.preventDefault();
        const formData = new FormData(event.target);
        router.get(route('platform.field-billing.index'), { month: formData.get('month') });
    };

    return (
        <AppShell header="Faturamento Field (licenças)">
            <Head title="Faturamento Field" />
            <div className="space-y-4 p-4">
                <form onSubmit={submitMonth} className="flex flex-wrap items-end gap-3">
                    <div>
                        <label className="text-sm font-medium text-gray-700 dark:text-gray-300">Mês</label>
                        <input
                            type="month"
                            name="month"
                            defaultValue={month}
                            className="mt-1 block rounded-md border-gray-300 dark:border-gray-600 dark:bg-gray-800"
                        />
                    </div>
                    <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm text-white">
                        Filtrar
                    </button>
                </form>
                <p className="text-sm text-gray-600 dark:text-gray-400">
                    Preço unitário configurado: {formatMoney(unitPrice)} / licença / mês
                </p>
                <p className="text-sm font-medium">
                    Total do período: {pluralizePt(totals.licenses ?? 0, 'licença', 'licenças')} · {formatMoney(totals.amount ?? 0)}
                </p>
                <div className="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                        <thead className="bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th className="px-4 py-2 text-left">Empresa</th>
                                <th className="px-4 py-2 text-right">Ativas</th>
                                <th className="px-4 py-2 text-right">Teto</th>
                                <th className="px-4 py-2 text-right">Total</th>
                                <th className="px-4 py-2 text-left">Status</th>
                                <th className="px-4 py-2 text-left">Financeiro</th>
                                <th className="px-4 py-2 text-left">Fiscal</th>
                                <th className="px-4 py-2 text-left">Ações</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                            {entries.map((entry) => (
                                <tr key={entry.id}>
                                    <td className="px-4 py-2">{entry.tenant_name}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{entry.active_licenses}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">{entry.license_cap ?? '—'}</td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {formatMoney(entry.total_amount)}
                                    </td>
                                    <td className="px-4 py-2">{entry.status}</td>
                                    <td className="px-4 py-2">
                                        {entry.tenant_financial_title_uuid ? (
                                            <span className="text-xs text-gray-600 dark:text-gray-400" title={entry.tenant_financial_title_uuid}>
                                                Título gerado
                                            </span>
                                        ) : entry.status === 'pending' && Number(entry.total_amount) > 0 ? (
                                            <button
                                                type="button"
                                                onClick={() => issueTitle(entry)}
                                                className="text-sm text-indigo-600 hover:underline dark:text-indigo-400"
                                            >
                                                Gerar título
                                            </button>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-2">
                                        {entry.tenant_fiscal_document_uuid ? (
                                            <span className="text-xs text-gray-600 dark:text-gray-400" title={entry.tenant_fiscal_document_uuid}>
                                                NFS-e gerada
                                            </span>
                                        ) : entry.tenant_financial_title_uuid && Number(entry.total_amount) > 0 ? (
                                            <button
                                                type="button"
                                                onClick={() => issueNfse(entry)}
                                                className="text-sm text-indigo-600 hover:underline dark:text-indigo-400"
                                            >
                                                Gerar NFS-e
                                            </button>
                                        ) : (
                                            '—'
                                        )}
                                    </td>
                                    <td className="px-4 py-2 space-x-2 whitespace-nowrap">
                                        {Number(entry.total_amount) > 0 && !entry.tenant_fiscal_document_uuid && (
                                            <button
                                                type="button"
                                                onClick={() => processFull(entry)}
                                                className="text-sm text-teal-700 hover:underline dark:text-teal-400"
                                            >
                                                Título + NFS-e
                                            </button>
                                        )}
                                        {entry.tenant_fiscal_document_uuid && (
                                            <button
                                                type="button"
                                                onClick={() => emitNfse(entry)}
                                                className="text-sm text-amber-700 hover:underline dark:text-amber-400"
                                            >
                                                Emitir
                                            </button>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                    {entries.length === 0 && (
                        <p className="p-6 text-center text-gray-500">Nenhum lançamento. Execute `field:issue-license-billing`.</p>
                    )}
                </div>
            </div>
        </AppShell>
    );
}
