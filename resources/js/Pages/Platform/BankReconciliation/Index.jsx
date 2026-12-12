import AppShell from '@/Layouts/AppShell';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import FileDropField from '@/Components/FileDropField';
import PrimaryButton from '@/Components/PrimaryButton';
import { formatMoney } from '@/utils/money';
import { formatDate } from '@/utils/datetime';
import { Head, useForm, usePage } from '@inertiajs/react';

export default function Index() {
    const { flash } = usePage().props;
    const form = useForm({ file: null });
    const ofxResult = flash?.ofxResult;

    const submit = (e) => {
        e.preventDefault();
        form.post(route('platform.bank-reconciliation.ofx'), { forceFormData: true });
    };

    return (
        <>
            <Head title="Conciliação bancária" />
            <AppShell>
                <form onSubmit={submit} className="max-w-lg rounded-lg bg-white p-4 shadow dark:bg-gray-900">
                    <p className="text-sm text-gray-600 dark:text-gray-400">Importe extrato OFX para sugerir conciliações com títulos financeiros.</p>
                    <FileDropField
                        accept=".ofx,.txt"
                        file={form.data.file}
                        onChange={(file) => form.setData('file', file)}
                        error={form.errors.file}
                        hint="Arraste o extrato OFX aqui ou clique para selecionar"
                        className="mt-4"
                    />
                    <PrimaryButton className="mt-4" disabled={form.processing}>Importar OFX</PrimaryButton>
                </form>

                {ofxResult && (
                    <div className="mt-6 rounded-lg bg-white p-4 shadow dark:bg-gray-900">
                        <h2 className="font-medium">Transações importadas</h2>
                        <div className="mt-4 overflow-x-auto">
                            <table className="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead>
                                    <tr>
                                        <th className="px-3 py-2 text-left text-xs uppercase text-gray-500">Data</th>
                                        <th className="px-3 py-2 text-left text-xs uppercase text-gray-500">Valor</th>
                                        <th className="px-3 py-2 text-left text-xs uppercase text-gray-500">Memo</th>
                                        <th className="px-3 py-2 text-left text-xs uppercase text-gray-500">Match</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                                    {(ofxResult.matches ?? []).map((row, index) => (
                                        <tr key={row.transaction?.fitid ?? index}>
                                            <td className="px-3 py-2 text-sm">{formatDate(row.transaction?.date)}</td>
                                            <td className="px-3 py-2 text-sm tabular-nums">{formatMoney(row.transaction?.amount ?? 0)}</td>
                                            <td className="px-3 py-2 text-sm">{row.transaction?.memo ?? '—'}</td>
                                            <td className="px-3 py-2 text-sm">
                                                {row.matched
                                                    ? `#${row.title.id} — ${row.title.description}`
                                                    : 'Sem correspondência'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                )}
                <SpecListAssistant
                    route="platform.bank-reconciliation.index"
                    entityType="financial_title"
                    title="Assistente de conciliação"
                    subtitle="Case o extrato com os títulos e prepare as baixas"
                    suggestions={['Encontre os títulos das linhas sem correspondência', 'Quais recebimentos do extrato ainda não têm título?', 'Prepare as baixas das linhas com casamento exato']}
                    emptyHint="Importe o OFX e peça para casar as linhas com os títulos; cada baixa passa pela sua confirmação."
                    extraContext={{
                        bank_statement: (ofxResult?.matches ?? []).map((row) => ({
                            date: row.transaction?.date ?? null,
                            amount: row.transaction?.amount ?? 0,
                            memo: row.transaction?.memo ?? '',
                            matched_title_id: row.matched ? row.title?.id ?? null : null,
                        })),
                    }}
                />
            </AppShell>
        </>
    );
}
