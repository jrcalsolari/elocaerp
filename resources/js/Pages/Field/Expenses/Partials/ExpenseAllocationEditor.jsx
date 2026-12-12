import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { formatMoney } from '@/utils/money';

function roundMoney(value) {
    return Math.round(Number(value) * 100) / 100;
}

/** @param {number} total @param {Array} rows */
export function equalSplitAllocations(total, rows) {
    const count = rows.length;
    if (count === 0) {
        return [];
    }
    const totalCents = Math.round(Number(total) * 100);
    const base = Math.floor(totalCents / count);
    const remainder = totalCents % count;

    return rows.map((row, index) => {
        const cents = base + (index < remainder ? 1 : 0);
        const amount = cents / 100;
        const share_percent = total > 0 ? roundMoney((amount / total) * 100) : roundMoney(100 / count);

        return { ...row, amount, share_percent };
    });
}

export function allocationsFromPercentages(total, rows) {
    const amountTotal = Number(total);
    if (!amountTotal || rows.length === 0) {
        return rows;
    }

    const withAmounts = rows.map((row) => {
        const pct = Number(row.share_percent) || 0;
        return { ...row, amount: roundMoney((pct / 100) * amountTotal) };
    });

    const sum = withAmounts.reduce((acc, row) => acc + row.amount, 0);
    const diff = roundMoney(amountTotal - sum);
    if (Math.abs(diff) >= 0.01 && withAmounts.length > 0) {
        const last = withAmounts.length - 1;
        withAmounts[last] = {
            ...withAmounts[last],
            amount: roundMoney(withAmounts[last].amount + diff),
        };
    }

    return withAmounts;
}

export default function ExpenseAllocationEditor({ allocations, onChange, totalAmount, error }) {
    const total = Number(totalAmount) || 0;
    const allocatedSum = allocations.reduce((acc, row) => acc + (Number(row.amount) || 0), 0);
    const diff = roundMoney(total - allocatedSum);
    const sumOk = Math.abs(diff) < 0.01;

    const updateRow = (index, patch) => {
        const next = allocations.map((row, i) => (i === index ? { ...row, ...patch } : row));
        onChange(next);
    };

    const onPercentChange = (index, value) => {
        const share_percent = Number(value) || 0;
        const amount = total > 0 ? roundMoney((share_percent / 100) * total) : 0;
        updateRow(index, { share_percent, amount });
    };

    const onAmountChange = (index, value) => {
        const amount = roundMoney(value);
        const share_percent = total > 0 ? roundMoney((amount / total) * 100) : 0;
        updateRow(index, { amount, share_percent });
    };

    const applyEqualSplit = () => {
        onChange(equalSplitAllocations(total, allocations));
    };

    if (allocations.length === 0) {
        return (
            <p className="text-sm text-gray-600 dark:text-gray-400">
                Selecione a visita para carregar as ordens de serviço envolvidas e o rateio sugerido.
            </p>
        );
    }

    return (
        <div className="space-y-2">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <p className="text-sm font-medium text-gray-800 dark:text-gray-200">Rateio por ordem de serviço</p>
                <SecondaryButton type="button" onClick={applyEqualSplit}>
                    Rateio igual
                </SecondaryButton>
            </div>

            {error ? <p className="text-sm text-red-600 dark:text-red-400">{error}</p> : null}

            <div className="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    <thead className="bg-gray-50 dark:bg-gray-900/50">
                        <tr>
                            <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">O.S.</th>
                            <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Visita</th>
                            <th className="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300 w-28">%</th>
                            <th className="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300 w-36">Valor</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-200 dark:divide-gray-700">
                        {allocations.map((row, index) => (
                            <tr key={`${row.commercial_document_id}-${index}`}>
                                <td className="px-3 py-2 font-medium text-gray-900 dark:text-gray-100">
                                    {row.service_order_number ?? '—'}
                                </td>
                                <td className="px-3 py-2 text-gray-700 dark:text-gray-300">
                                    #{row.visit_sequence ?? '—'}
                                </td>
                                <td className="px-3 py-2 text-right">
                                    <TextInput
                                        type="number"
                                        min={0}
                                        max={100}
                                        step="0.01"
                                        className="block w-full text-right"
                                        value={row.share_percent ?? ''}
                                        onChange={(e) => onPercentChange(index, e.target.value)}
                                    />
                                </td>
                                <td className="px-3 py-2 text-right">
                                    <TextInput
                                        type="number"
                                        min={0}
                                        step="0.01"
                                        className="block w-full text-right"
                                        value={row.amount ?? ''}
                                        onChange={(e) => onAmountChange(index, e.target.value)}
                                    />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                    <tfoot className="bg-gray-50 dark:bg-gray-900/50">
                        <tr>
                            <td colSpan={2} className="px-3 py-2 text-right font-medium text-gray-700 dark:text-gray-300">
                                Total rateado
                            </td>
                            <td className="px-3 py-2 text-right text-gray-600 dark:text-gray-400">
                                {total > 0 ? `${roundMoney(allocations.reduce((a, r) => a + (Number(r.share_percent) || 0), 0))}%` : '—'}
                            </td>
                            <td className={`px-3 py-2 text-right font-semibold ${sumOk ? 'text-gray-900 dark:text-gray-100' : 'text-red-600 dark:text-red-400'}`}>
                                {formatMoney(allocatedSum)}
                                {!sumOk && total > 0 ? (
                                    <span className="block text-xs font-normal">
                                        Diferença: {formatMoney(diff)}
                                    </span>
                                ) : null}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p className="text-xs text-gray-500 dark:text-gray-400">
                Inclui O.S. do mesmo dia e local da visita selecionada (ou do dia, se o endereço não estiver definido).
            </p>
        </div>
    );
}
