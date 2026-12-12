import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormField from '@/Components/Form/FormField';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';

export default function PurchaseInstallmentsEditor({ payments = [], onChange, paymentMethods = [], errors = {} }) {
    const updateRow = (index, patch) => {
        const next = payments.map((row, rowIndex) => (rowIndex === index ? { ...row, ...patch } : row));
        onChange(next);
    };

    const addRow = () => {
        onChange([
            ...payments,
            {
                installment_number: String(payments.length + 1).padStart(3, '0'),
                due_date: '',
                amount: '',
                payment_method: '',
            },
        ]);
    };

    const removeRow = (index) => {
        onChange(payments.filter((_, rowIndex) => rowIndex !== index));
    };

    if (!payments.length) {
        return (
            <div className="rounded-lg border border-dashed border-gray-300 p-4 text-sm text-gray-500 dark:border-gray-600">
                Nenhuma parcela definida.
                <SecondaryButton type="button" className="mt-3" onClick={addRow}>
                    Adicionar parcela
                </SecondaryButton>
            </div>
        );
    }

    return (
        <div className="space-y-3">
            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead>
                        <tr className="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-500 dark:border-gray-700">
                            <th className="py-2 pr-3">Vencimento</th>
                            <th className="py-2 pr-3">Valor</th>
                            <th className="py-2 pr-3">Forma pagamento</th>
                            <th className="py-2 w-10" />
                        </tr>
                    </thead>
                    <tbody>
                        {payments.map((row, index) => (
                            <tr key={`payment-${index}`} className="border-b border-gray-100 dark:border-gray-800">
                                <td className="py-2 pr-3">
                                    <TextInput
                                        type="date"
                                        className="block w-full min-w-[9rem]"
                                        value={row.due_date ?? ''}
                                        onChange={(event) => updateRow(index, { due_date: event.target.value })}
                                    />
                                </td>
                                <td className="py-2 pr-3">
                                    <CurrencyInput
                                        className="block w-full min-w-[8rem]"
                                        value={row.amount ?? ''}
                                        onChange={(event) => updateRow(index, { amount: event.target.value })}
                                    />
                                </td>
                                <td className="py-2 pr-3">
                                    <select
                                        className="block w-full min-w-[10rem] rounded-md border-gray-300 text-sm shadow-sm dark:border-gray-600 dark:bg-gray-900"
                                        value={row.payment_method ?? ''}
                                        onChange={(event) => updateRow(index, { payment_method: event.target.value })}
                                    >
                                        <option value="">Padrão da compra</option>
                                        {paymentMethods.map((method) => (
                                            <option key={method.id} value={method.name}>{method.name}</option>
                                        ))}
                                    </select>
                                </td>
                                <td className="py-2">
                                    <button
                                        type="button"
                                        className="text-gray-400 hover:text-red-600"
                                        onClick={() => removeRow(index)}
                                        aria-label="Remover parcela"
                                    >
                                        ×
                                    </button>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {errors.payments && <p className="text-sm text-red-600">{errors.payments}</p>}
            <SecondaryButton type="button" onClick={addRow}>
                Adicionar parcela
            </SecondaryButton>
        </div>
    );
}
