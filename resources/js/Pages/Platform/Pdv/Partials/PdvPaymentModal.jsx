import FullscreenModal from '@/Components/FullscreenModal';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { formatMoney } from '@/utils/money';

export default function PdvPaymentModal({
    open,
    onClose,
    total,
    cart = [],
    paymentMethods = [],
    onConfirm,
}) {
    const [payments, setPayments] = useState([]);
    const [discountValue, setDiscountValue] = useState('0');
    const [pendingMethod, setPendingMethod] = useState(paymentMethods[0]?.name ?? 'Dinheiro');
    const [pendingAmount, setPendingAmount] = useState('');
    const methodSelectRef = useRef(null);
    const amountInputRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return;
        }

        setPayments([]);
        setDiscountValue('0');
        setPendingAmount('');
        setPendingMethod(paymentMethods[0]?.name ?? 'Dinheiro');
    }, [open, paymentMethods]);

    const orderDiscount = Number(discountValue) || 0;
    const subtotal = total;
    const payable = Math.max(0, subtotal - orderDiscount);

    const paidTotal = useMemo(
        () => payments.reduce((sum, row) => sum + Number(row.amount || 0), 0),
        [payments],
    );

    const remaining = Math.max(0, round2(payable - paidTotal));
    const change = Math.max(0, round2(paidTotal - payable));
    const cashPaid = useMemo(
        () => payments
            .filter((row) => isCashMethod(row.payment_method, paymentMethods))
            .reduce((sum, row) => sum + Number(row.amount || 0), 0),
        [payments, paymentMethods],
    );
    const changeWithoutCash = change > round2(cashPaid) + 0.009;

    const handlersRef = useRef({});

    const addPayment = useCallback(() => {
        const amount = Number(handlersRef.current.pendingAmount) || handlersRef.current.remaining;

        if (amount <= 0) {
            return;
        }

        setPayments((prev) => [...prev, {
            payment_method: handlersRef.current.pendingMethod,
            amount: round2(amount),
        }]);
        setPendingAmount('');
    }, []);

    const handleFinalize = useCallback(() => {
        const ctx = handlersRef.current;

        if (ctx.remaining > 0.009 || ctx.changeWithoutCash) {
            return;
        }

        if (ctx.payments.length === 0) {
            ctx.onConfirm({
                payments: null,
                payment_method: ctx.pendingMethod,
                payment_terms: 'cash',
                installments_count: 1,
                discount: ctx.orderDiscount,
            });
            return;
        }

        if (ctx.payments.length === 1) {
            ctx.onConfirm({
                payments: [ctx.payments[0]],
                payment_method: ctx.payments[0].payment_method,
                payment_terms: 'cash',
                installments_count: 1,
                discount: ctx.orderDiscount,
            });
            return;
        }

        ctx.onConfirm({ payments: ctx.payments, discount: ctx.orderDiscount });
    }, []);

    const cyclePaymentMethod = useCallback(() => {
        if (paymentMethods.length === 0) {
            methodSelectRef.current?.focus();
            return;
        }

        const currentIndex = paymentMethods.findIndex(
            (method) => method.name === handlersRef.current.pendingMethod,
        );
        const nextIndex = currentIndex >= 0
            ? (currentIndex + 1) % paymentMethods.length
            : 0;
        setPendingMethod(paymentMethods[nextIndex].name);
        amountInputRef.current?.focus();
    }, [paymentMethods]);

    handlersRef.current = {
        pendingAmount,
        pendingMethod,
        remaining,
        payments,
        orderDiscount,
        onConfirm,
        changeWithoutCash,
    };

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const handleKeyDown = (event) => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) {
                return;
            }

            const code = event.code;
            const key = event.key;

            if (code === 'F2' || key === 'F2') {
                event.preventDefault();
                cyclePaymentMethod();
                return;
            }

            if (code === 'F3' || key === 'F3') {
                event.preventDefault();
                addPayment();
                return;
            }

            if (code === 'F6' || key === 'F6') {
                event.preventDefault();
                handleFinalize();
                return;
            }

            if (code === 'F8' || key === 'F8') {
                event.preventDefault();
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown, true);

        return () => window.removeEventListener('keydown', handleKeyDown, true);
    }, [open, cyclePaymentMethod, addPayment, handleFinalize, onClose]);

    if (!open) {
        return null;
    }

    const removePayment = (index) => {
        setPayments((prev) => prev.filter((_, i) => i !== index));
    };

    return (
        <FullscreenModal show onClose={onClose} zIndex={9995}>
            <div className="flex h-full flex-col bg-[#dfe3e8]" data-tour-surface="overlay" data-tour-overlay="create">
                <header className="flex shrink-0 items-center justify-between bg-[#1e293b] px-6 py-4 text-white">
                    <h2 className="text-xl font-bold uppercase tracking-wide">Pagamento</h2>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded border border-white/30 px-4 py-2 text-sm font-bold uppercase hover:bg-white/10"
                    >
                        Cancelar (F8)
                    </button>
                </header>

                <div className="grid min-h-0 flex-1 grid-cols-1 gap-4 p-4 xl:grid-cols-[1fr_380px]">
                    <section className="flex min-h-0 flex-col rounded-lg border-2 border-slate-400 bg-white shadow-sm">
                        <div className="border-b-2 border-slate-300 bg-slate-700 px-4 py-2 text-sm font-bold uppercase tracking-wide text-white">
                            Itens da compra
                        </div>
                        <div className="min-h-0 flex-1 overflow-auto">
                            <table className="w-full text-sm">
                                <thead className="sticky top-0 bg-slate-100 text-xs uppercase tracking-wide text-slate-600">
                                    <tr>
                                        <th className="px-4 py-2 text-left">Qtd</th>
                                        <th className="px-4 py-2 text-left">Produto</th>
                                        <th className="px-4 py-2 text-right">Unit.</th>
                                        <th className="px-4 py-2 text-right">Desc.</th>
                                        <th className="px-4 py-2 text-right">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {cart.map((line) => (
                                        <tr key={line.product_id} className="border-t border-slate-200">
                                            <td className="px-4 py-2 font-semibold">{line.quantity}</td>
                                            <td className="px-4 py-2">{line.name}</td>
                                            <td className="px-4 py-2 text-right">{formatMoney(line.unit_price)}</td>
                                            <td className="px-4 py-2 text-right">{formatMoney(line.discount)}</td>
                                            <td className="px-4 py-2 text-right font-bold">{formatMoney(line.total)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <aside className="flex flex-col gap-4">
                        <div className="rounded-lg border-2 border-slate-400 bg-white p-4 shadow-sm">
                            <p className="text-xs font-bold uppercase tracking-wide text-slate-500">Forma de pagamento</p>
                            <select
                                ref={methodSelectRef}
                                value={pendingMethod}
                                onChange={(e) => setPendingMethod(e.target.value)}
                                className="mt-2 block w-full rounded border-2 border-slate-300 px-3 py-3 text-base font-semibold"
                            >
                                {paymentMethods.map((method) => (
                                    <option key={method.id} value={method.name}>{method.name}</option>
                                ))}
                            </select>

                            <p className="mt-4 text-xs font-bold uppercase tracking-wide text-slate-500">Valor</p>
                            <input
                                ref={amountInputRef}
                                type="number"
                                step="0.01"
                                min="0"
                                value={pendingAmount}
                                placeholder={remaining.toFixed(2)}
                                onChange={(e) => setPendingAmount(e.target.value)}
                                className="mt-2 block w-full rounded border-2 border-slate-300 px-3 py-3 text-xl font-bold"
                            />

                            <button
                                type="button"
                                onClick={addPayment}
                                disabled={remaining <= 0}
                                className="mt-3 w-full rounded bg-blue-600 py-3 text-sm font-bold uppercase tracking-wide text-white hover:bg-blue-700 disabled:opacity-50"
                            >
                                Confirmar pagamento (F3)
                            </button>
                        </div>

                        <div className="rounded-lg border-2 border-slate-400 bg-white p-4 shadow-sm">
                            <p className="text-xs font-bold uppercase tracking-wide text-slate-500">Desconto no pedido (R$)</p>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                value={discountValue}
                                onChange={(e) => setDiscountValue(e.target.value)}
                                className="mt-2 block w-full rounded border-2 border-slate-300 px-3 py-2 text-lg font-semibold"
                            />
                        </div>

                        <div className="flex-1 rounded-lg border-2 border-slate-400 bg-white p-4 shadow-sm">
                            <p className="text-xs font-bold uppercase tracking-wide text-slate-500">Pagamentos</p>
                            <ul className="mt-2 space-y-2">
                                {payments.length === 0 && (
                                    <li className="text-sm text-slate-500">Nenhum pagamento informado.</li>
                                )}
                                {payments.map((row, index) => (
                                    <li key={`${row.payment_method}-${index}`} className="flex items-center justify-between gap-2 rounded bg-slate-50 px-3 py-2">
                                        <span className="text-sm font-medium">{row.payment_method}</span>
                                        <span className="font-bold">{formatMoney(row.amount)}</span>
                                        <button type="button" onClick={() => removePayment(index)} className="text-red-600 hover:text-red-800">×</button>
                                    </li>
                                ))}
                            </ul>

                            <dl className="mt-4 space-y-2 border-t border-slate-200 pt-4 text-sm">
                                <div className="flex justify-between">
                                    <dt className="font-semibold uppercase text-slate-500">Subtotal</dt>
                                    <dd className="font-bold">{formatMoney(subtotal)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="font-semibold uppercase text-slate-500">Descontos</dt>
                                    <dd className="font-bold">{formatMoney(orderDiscount)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="font-semibold uppercase text-slate-500">Pagamentos</dt>
                                    <dd className="font-bold">{formatMoney(paidTotal)}</dd>
                                </div>
                                <div className="flex justify-between">
                                    <dt className="font-semibold uppercase text-slate-500">Troco</dt>
                                    <dd className="font-bold text-emerald-700">{formatMoney(changeWithoutCash ? 0 : change)}</dd>
                                </div>
                                {changeWithoutCash && (
                                    <p className="rounded bg-red-50 px-3 py-2 text-sm font-semibold text-red-700" role="alert">
                                        Os pagamentos passam do total em {formatMoney(change)}, e o troco só pode sair do dinheiro ({formatMoney(cashPaid)} em dinheiro). Ajuste o valor da forma de pagamento.
                                    </p>
                                )}
                                <div className="flex justify-between border-t border-slate-300 pt-2 text-base">
                                    <dt className="font-bold uppercase">Total a pagar</dt>
                                    <dd className="text-2xl font-black text-emerald-700">{formatMoney(remaining)}</dd>
                                </div>
                            </dl>
                        </div>

                        <button
                            type="button"
                            onClick={handleFinalize}
                            disabled={remaining > 0.009 || changeWithoutCash}
                            className="w-full rounded-lg bg-emerald-600 py-5 text-xl font-black uppercase tracking-wide text-white shadow-lg hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            Finalizar venda (F6)
                        </button>
                    </aside>
                </div>

                <footer className="shrink-0 border-t-2 border-slate-400 bg-[#1e293b] px-6 py-2 text-xs text-slate-300">
                    <ul className="flex flex-wrap gap-x-6 gap-y-1">
                        <li><kbd className="font-mono text-white">F2</kbd> Mudar forma de pagamento</li>
                        <li><kbd className="font-mono text-white">F3</kbd> Confirmar pagamento</li>
                        <li><kbd className="font-mono text-white">F6</kbd> Finalizar venda</li>
                        <li><kbd className="font-mono text-white">F8</kbd> Cancelar</li>
                    </ul>
                </footer>
            </div>
        </FullscreenModal>
    );
}

function isCashMethod(name, paymentMethods) {
    const normalized = String(name ?? '').toLowerCase();
    const method = paymentMethods.find((item) => String(item.name ?? '').toLowerCase() === normalized);

    return method?.type === 'cash' || normalized === 'dinheiro';
}

function round2(value) {
    return Math.round(Number(value) * 100) / 100;
}
