import Icon from '@/Components/Icon';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

const OPERATIONS = [
    {
        id: 'supply',
        label: 'Reforço',
        description: 'Entrada de dinheiro no caixa',
        icon: 'circle-plus',
        accent: 'border-emerald-200 bg-emerald-50 text-emerald-900 dark:border-emerald-900/50 dark:bg-emerald-950/30 dark:text-emerald-100',
        activeRing: 'ring-emerald-500',
    },
    {
        id: 'withdrawal',
        label: 'Sangria',
        description: 'Retirada de dinheiro do caixa',
        icon: 'circle-minus',
        accent: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100',
        activeRing: 'ring-amber-500',
    },
    {
        id: 'close',
        label: 'Fechar caixa',
        description: 'Encerrar sessão e conferir saldo',
        icon: 'lock',
        accent: 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900/50 dark:bg-rose-950/30 dark:text-rose-100',
        activeRing: 'ring-rose-500',
    },
];

function OperationTile({ operation, active, onSelect }) {
    return (
        <button
            type="button"
            onClick={() => onSelect(operation.id)}
            className={[
                'flex flex-col items-start rounded-xl border p-5 text-left transition',
                operation.accent,
                active ? `ring-2 ${operation.activeRing} shadow-sm` : 'hover:shadow-md',
            ].join(' ')}
        >
            <Icon name={operation.icon} className="mb-3 text-2xl opacity-80" />
            <span className="text-base font-semibold">{operation.label}</span>
            <span className="mt-1 text-sm opacity-80">{operation.description}</span>
        </button>
    );
}

function SummaryMetric({ label, value }) {
    return (
        <div className="rounded-lg border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
            <p className="text-xs uppercase tracking-wide text-gray-500">{label}</p>
            <p className="mt-1 text-lg font-semibold text-gray-900 dark:text-gray-100">{value}</p>
        </div>
    );
}

export default function CashOperationsPanel({ openSession, sessionSummary, onCancel }) {
    const sessionId = openSession?.id;
    const [activeOp, setActiveOp] = useState('withdrawal');

    const supplyForm = useForm({ amount: '', post_to_financial: true, notes: '' });
    const withdrawalForm = useForm({ amount: '', post_to_financial: false, notes: '' });
    const closeForm = useForm({ counted_balance: '', post_to_financial: false, post_variance_to_financial: true });

    const postOptions = {
        preserveScroll: true,
        preserveUrl: true,
        onSuccess: () => onCancel?.(),
    };

    const activeOperation = useMemo(
        () => OPERATIONS.find((op) => op.id === activeOp) ?? OPERATIONS[0],
        [activeOp],
    );

    const sections = sessionSummary?.sections ?? {};

    return (
        <div className="flex min-h-0 flex-1 flex-col gap-6">
            <div className="grid gap-4 sm:grid-cols-3 xl:grid-cols-6">
                <SummaryMetric
                    label="Saldo Dinheiro esperado"
                    value={formatMoney(sessionSummary?.expected_cash_balance)}
                />
                {/* QA2-X-025: o resumo do backend vem por seção (received/total), não por forma de pagamento. */}
                <SummaryMetric label="Abertura" value={formatMoney(Number(sections.opening?.total ?? 0) || Number(openSession?.opening_balance ?? 0))} />
                <SummaryMetric label="Vendas (Dinheiro)" value={formatMoney(Number(sections.sales?.received ?? 0))} />
                {/* QA2-X-026: todos os componentes do saldo esperado (abertura + vendas + reforços − sangrias − reembolsos). */}
                <SummaryMetric label="Reforços" value={formatMoney(Number(sections.supply?.total ?? 0))} />
                <SummaryMetric label="Sangrias" value={formatMoney(Number(sections.withdrawal?.total ?? 0))} />
                <SummaryMetric label="Reembolsos (Dinheiro)" value={formatMoney(Number(sections.returns?.paid ?? 0))} />
            </div>

            <div className="rounded-xl border border-gray-200 bg-white px-5 py-4 dark:border-gray-700 dark:bg-gray-900">
                <p className="text-sm text-gray-500">
                    {openSession?.branch?.name ?? 'Filial'} · {openSession?.financial_account?.name ?? 'Conta caixa'}
                </p>
                <p className="text-xs text-gray-400">Sessão {openSession?.id?.slice(0, 8)}</p>
            </div>

            <div className="grid gap-4 md:grid-cols-3">
                {OPERATIONS.map((operation) => (
                    <OperationTile
                        key={operation.id}
                        operation={operation}
                        active={activeOp === operation.id}
                        onSelect={setActiveOp}
                    />
                ))}
            </div>

            <div className="grid flex-1 gap-6 lg:grid-cols-3">
                <div className="rounded-xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-900 lg:col-span-2">
                    <h3 className="mb-4 text-lg font-semibold text-gray-900 dark:text-gray-100">
                        {activeOperation.label}
                    </h3>

                    {activeOp === 'supply' && (
                        <form
                            id="pdv-supply-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                supplyForm.post(route('platform.pdv.supply', sessionId), postOptions);
                            }}
                            className="space-y-4"
                        >
                            <FormField label="Valor do reforço" required error={getFieldError(supplyForm.errors, 'amount')}>
                                <TextInput
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={supplyForm.data.amount}
                                    onChange={(e) => supplyForm.setData('amount', e.target.value)}
                                    className="text-lg"
                                    autoFocus
                                />
                            </FormField>
                            <label className="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input
                                    type="checkbox"
                                    checked={supplyForm.data.post_to_financial}
                                    onChange={(e) => supplyForm.setData('post_to_financial', e.target.checked)}
                                />
                                Lançar reforço no financeiro
                            </label>
                            <FormActions
                                formId="pdv-supply-form"
                                processing={supplyForm.processing}
                                submitLabel="Confirmar reforço"
                                onCancel={onCancel}
                            />
                        </form>
                    )}

                    {activeOp === 'withdrawal' && (
                        <form
                            id="pdv-withdrawal-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                withdrawalForm.post(route('platform.pdv.withdrawal', sessionId), postOptions);
                            }}
                            className="space-y-4"
                        >
                            <FormField label="Valor da sangria" required error={getFieldError(withdrawalForm.errors, 'amount')}>
                                <TextInput
                                    type="number"
                                    step="0.01"
                                    min="0.01"
                                    value={withdrawalForm.data.amount}
                                    onChange={(e) => withdrawalForm.setData('amount', e.target.value)}
                                    className="text-lg"
                                    autoFocus
                                />
                            </FormField>
                            <label className="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input
                                    type="checkbox"
                                    checked={withdrawalForm.data.post_to_financial}
                                    onChange={(e) => withdrawalForm.setData('post_to_financial', e.target.checked)}
                                />
                                Lançar sangria no financeiro
                            </label>
                            <FormActions
                                formId="pdv-withdrawal-form"
                                processing={withdrawalForm.processing}
                                submitLabel="Confirmar sangria"
                                onCancel={onCancel}
                            />
                        </form>
                    )}

                    {activeOp === 'close' && (
                        <form
                            id="pdv-close-form"
                            onSubmit={(e) => {
                                e.preventDefault();
                                closeForm.post(route('platform.pdv.close-cash', sessionId), postOptions);
                            }}
                            className="space-y-4"
                        >
                            <p className="text-sm text-gray-600 dark:text-gray-400">
                                Informe o valor contado em dinheiro para calcular diferença de fechamento.
                            </p>
                            <FormField label="Valor contado" error={getFieldError(closeForm.errors, 'counted_balance')}>
                                <TextInput
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={closeForm.data.counted_balance}
                                    onChange={(e) => closeForm.setData('counted_balance', e.target.value)}
                                    className="text-lg"
                                    placeholder={String(sessionSummary?.expected_cash_balance ?? '')}
                                    autoFocus
                                />
                            </FormField>
                            <label className="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <input
                                    type="checkbox"
                                    checked={closeForm.data.post_variance_to_financial}
                                    onChange={(e) => closeForm.setData('post_variance_to_financial', e.target.checked)}
                                />
                                Lançar diferença no financeiro
                            </label>
                            <FormActions
                                formId="pdv-close-form"
                                processing={closeForm.processing}
                                submitLabel="Fechar caixa"
                                onCancel={onCancel}
                            />
                        </form>
                    )}
                </div>

                <aside className="space-y-4">
                    <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                        <h4 className="mb-3 font-medium text-gray-900 dark:text-gray-100">Formas de pagamento</h4>
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-gray-500">
                                    <th className="pb-2">Forma</th>
                                    <th className="pb-2 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                {(sessionSummary?.payment_breakdown ?? []).map((row) => (
                                    <tr key={row.payment_method} className="border-t border-gray-100 dark:border-gray-800">
                                        <td className="py-2">{row.payment_method}</td>
                                        <td className="py-2 text-right">{formatMoney(row.total)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <div className="rounded-xl border border-indigo-100 bg-indigo-50/60 p-4 dark:border-indigo-900/40 dark:bg-indigo-950/20">
                        <p className="text-xs uppercase tracking-wide text-indigo-600 dark:text-indigo-300">Conferência</p>
                        <p className="mt-2 text-2xl font-bold text-gray-900 dark:text-gray-100">
                            {formatMoney(sessionSummary?.expected_cash_balance)}
                        </p>
                        <p className="text-sm text-gray-500">Saldo esperado em Dinheiro</p>
                    </div>
                </aside>
            </div>
        </div>
    );
}
