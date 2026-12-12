import { useConfirm } from '@/Components/ConfirmDialog';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import Icon from '@/Components/Icon';
import ListRecordLink from '@/Components/ListRecordLink';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import PdvPaymentModal from '@/Pages/Platform/Pdv/Partials/PdvPaymentModal';
import PdvSaleCompleteModal from '@/Pages/Platform/Pdv/Partials/PdvSaleCompleteModal';
import { pdvPrintPreviewOptions } from '@/Pages/Platform/Pdv/pdvZIndex';
import { PDV_TERMINAL_SHORTCUTS } from '@/Pages/Platform/Pdv/pdvTerminalShortcuts';
import { usePdvTerminalShortcuts } from '@/Pages/Platform/Pdv/usePdvTerminalShortcuts';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { router, usePage } from '@inertiajs/react';
import axios from 'axios';
import { useCallback, useEffect, useMemo, useRef, useState, forwardRef } from 'react';
import { formatMoney } from '@/utils/money';

export default function TerminalPanel({
    openSession,
    sessionSummary,
    paymentMethods = [],
    partners = [],
    salespeople = [],
    defaultConsumerPartner = null,
    currentOperator = null,
    emitNfceMode = '0',
    requireSalesperson = false,
    requirePartner = false,
    completedSale: incomingCompletedSale = null,
    openSale = null,
    onOpenCashOps,
    onShowShortcuts,
    shortcutsBlocked = false,
    reloadKeys = ['terminal', 'modalProps'],
}) {
    const confirm = useConfirm();
    const flashError = usePage().props.flash?.error;
    const panelRef = useRef(null);
    const searchRef = useRef(null);
    const qtyRef = useRef(null);
    const shortcutBlockRef = useRef(false);
    const shortcutHandlersRef = useRef({});

    const [search, setSearch] = useState('');
    const [searchResults, setSearchResults] = useState([]);
    const [selectedProduct, setSelectedProduct] = useState(null);
    const [quantity, setQuantity] = useState('1');
    const [unitPrice, setUnitPrice] = useState('');
    const [discount, setDiscount] = useState('0');
    const [discountMode, setDiscountMode] = useState('amount');
    const [cart, setCart] = useState([]);
    const [payOpen, setPayOpen] = useState(false);
    const [completedSale, setCompletedSale] = useState(null);
    const [partnerId, setPartnerId] = useState(defaultConsumerPartner?.id ?? '');
    const [showPartnerField, setShowPartnerField] = useState(Boolean(requirePartner));
    const [salespersonId, setSalespersonId] = useState('');
    const [actionError, setActionError] = useState(null);
    const checkoutPendingRef = useRef(false);
    const completedSaleIdRef = useRef(null);

    const { open: openPrintPreview } = usePrintPreview();

    const resetEntry = useCallback(() => {
        setSearch('');
        setSearchResults([]);
        setSelectedProduct(null);
        setQuantity('1');
        setUnitPrice('');
        setDiscount('0');
        setDiscountMode('amount');
        searchRef.current?.focus();
    }, []);

    const startNewSale = useCallback(() => {
        setCompletedSale(null);
        setCart([]);
        setPayOpen(false);
        setActionError(null);
        resetEntry();
    }, [resetEntry]);

    useEffect(() => {
        if (!incomingCompletedSale?.id) {
            return;
        }

        completedSaleIdRef.current = incomingCompletedSale.id;
        setCompletedSale(incomingCompletedSale);
        setCart([]);
        setActionError(null);
    }, [incomingCompletedSale?.id]);

    useEffect(() => {
        if (!openSale?.id || openSale.id === completedSaleIdRef.current) {
            return;
        }

        setCart((openSale.items ?? []).map((line) => ({
            product_id: line.product_id,
            name: line.name,
            sku: line.sku,
            quantity: line.quantity,
            unit_price: line.unit_price,
            discount: line.discount ?? 0,
            total: line.total,
        })));
        if (openSale.partner_id) {
            setPartnerId(openSale.partner_id);
        }
        if (openSale.salesperson_id) {
            setSalespersonId(openSale.salesperson_id);
        }
        if (openSale.rejection) {
            setActionError(openSale.rejection);
        }
    }, [openSale]);

    useTenantChannel(
        openSession ? `pdv.${openSession.id}` : null,
        '.pdv.session.updated',
        useCallback(() => {
            if (checkoutPendingRef.current) {
                return;
            }

            router.reload({ only: reloadKeys, preserveScroll: true, preserveUrl: true });
        }, [reloadKeys]),
    );

    const lineDiscountValue = useMemo(() => {
        const qty = Number(quantity) || 0;
        const unit = Number(unitPrice) || 0;
        const raw = Number(discount) || 0;
        const gross = qty * unit;

        if (discountMode === 'percent') {
            return round2(gross * (raw / 100));
        }

        return raw;
    }, [quantity, unitPrice, discount, discountMode]);

    const lineTotal = useMemo(() => {
        const qty = Number(quantity) || 0;
        const unit = Number(unitPrice) || 0;

        return Math.max(0, round2((qty * unit) - lineDiscountValue));
    }, [quantity, unitPrice, lineDiscountValue]);

    const cartTotal = useMemo(
        () => cart.reduce((sum, line) => sum + Number(line.total || 0), 0),
        [cart],
    );

    const partnerLabel = useMemo(() => {
        if (!partnerId) {
            return 'AO CONSUMIDOR';
        }

        return partners.find((p) => String(p.id) === String(partnerId))?.name
            ?? defaultConsumerPartner?.name
            ?? 'Cliente';
    }, [partnerId, partners, defaultConsumerPartner]);

    const operatorLabel = currentOperator?.name ?? 'Operador';

    const searchProducts = async (query) => {
        setSearch(query);
        if (!query || query.length < 2) {
            setSearchResults([]);
            return;
        }

        const { data } = await axios.get(route('platform.pdv.products.lookup'), { params: { q: query } });
        setSearchResults(data.products ?? []);
    };

    const pickProduct = (product) => {
        setSelectedProduct(product);
        setSearch(product.name);
        setUnitPrice(String(product.sale_price ?? 0));
        setQuantity('1');
        setDiscount('0');
        setSearchResults([]);
        qtyRef.current?.focus();
    };

    const resolveProductFromSearch = async () => {
        if (selectedProduct) {
            return selectedProduct;
        }

        if (!search || search.length < 2) {
            return null;
        }

        const { data } = await axios.get(route('platform.pdv.products.lookup'), { params: { q: search } });
        const products = data.products ?? [];

        if (products.length === 1) {
            pickProduct(products[0]);
            return products[0];
        }

        if (products.length > 1) {
            setSearchResults(products);
        }

        return null;
    };

    const addCurrentLine = useCallback(async () => {
        let product = selectedProduct;

        if (!product) {
            product = await resolveProductFromSearch();
        }

        if (!product) {
            searchRef.current?.focus();
            return;
        }

        const qty = Number(quantity) || 1;
        const price = Number(unitPrice) || Number(product.sale_price ?? 0);
        const disc = lineDiscountValue;
        const total = Math.max(0, round2((qty * price) - disc));

        setCart((prev) => {
            const existing = prev.find((line) => line.product_id === product.id);
            if (existing) {
                return prev.map((line) => line.product_id === product.id
                    ? {
                        ...line,
                        quantity: line.quantity + qty,
                        unit_price: price,
                        discount: round2((line.discount || 0) + disc),
                        total: round2(line.total + total),
                    }
                    : line);
            }

            return [...prev, {
                product_id: product.id,
                name: product.name,
                sku: product.sku,
                quantity: qty,
                unit_price: price,
                discount: disc,
                total,
            }];
        });

        resetEntry();
    }, [selectedProduct, search, quantity, unitPrice, lineDiscountValue, resetEntry]);

    const removeFromCart = (productId) => {
        setCart((prev) => prev.filter((line) => line.product_id !== productId));
    };

    const holdSale = () => {
        setActionError(null);
        router.post(route('platform.pdv.hold-sale'), {
            partner_id: partnerId || null,
            items: cart.map((line) => ({
                product_id: line.product_id,
                quantity: line.quantity,
                unit_price: line.unit_price,
                discount: line.discount,
            })),
        }, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: () => setCart([]),
        });
    };

    const finalizeWithPayment = (paymentData) => {
        if (requirePartner && !partnerId) {
            setActionError('Indique o cliente antes de finalizar a venda.');
            setShowPartnerField(true);
            return;
        }

        if (requireSalesperson && !salespersonId) {
            setActionError('Indique o vendedor antes de finalizar a venda.');
            return;
        }

        setActionError(null);
        submitCheckout({
            ...paymentData,
            discount: paymentData.discount ?? 0,
            transmit: !openSale,
        });
    };

    const submitCheckout = (extra) => {
        checkoutPendingRef.current = true;
        router.post(route('platform.pdv.finalize-sale'), {
            sale_id: openSale?.id ?? null,
            partner_id: partnerId || null,
            salesperson_id: salespersonId || null,
            items: cart.map((line) => ({
                product_id: line.product_id,
                quantity: line.quantity,
                unit_price: line.unit_price,
                discount: line.discount,
            })),
            ...extra,
        }, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: (page) => {
                const sale = page.props.terminal?.completedSale;
                const pending = page.props.terminal?.openSale;
                const error = page.props.flash?.error;
                setPayOpen(false);
                resetEntry();
                if (sale?.id) {
                    completedSaleIdRef.current = sale.id;
                    setCompletedSale(sale);
                    setCart([]);
                    setActionError(null);

                    return;
                }
                if (pending?.rejection || (typeof error === 'string' && error !== '')) {
                    setCompletedSale(null);
                    setActionError(pending?.rejection || error);

                    return;
                }
                if (!pending?.id) {
                    setCart([]);
                    setActionError(null);
                }
            },
            onFinish: () => {
                checkoutPendingRef.current = false;
                router.reload({ only: reloadKeys, preserveScroll: true, preserveUrl: true });
            },
            onError: (errors) => {
                const message = errors?.sale
                    ?? errors?.items
                    ?? (errors && Object.values(errors).flat()[0]);
                setPayOpen(false);
                setActionError(message || 'Não foi possível finalizar a venda. Verifique os dados e tente novamente.');
            },
        });
    };

    const transmitOpenSale = () => {
        if (!openSale) {
            return;
        }

        setActionError(null);
        submitCheckout({
            discount: openSale.discount ?? 0,
            transmit: true,
            payment_method: openSale.payment_method,
            payment_terms: openSale.payment_terms,
            installments_count: openSale.installments_count,
            payments: openSale.payments,
        });
    };

    const cancelOpenSale = async () => {
        if (!openSale) {
            return;
        }

        const accepted = await confirm({
            title: 'Cancelar venda?',
            message: `${openSale.number ?? 'Esta venda'} permanece em aberto porque a NFC-e não foi autorizada. Cancelar descarta o pedido.`,
            confirmLabel: 'Cancelar venda',
            cancelLabel: 'Voltar',
            variant: 'danger',
        });

        if (!accepted) {
            return;
        }

        router.post(route('platform.pdv.sales.cancel', openSale.id), {}, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: () => {
                setCart([]);
                setActionError(null);
                router.reload({ only: reloadKeys, preserveScroll: true, preserveUrl: true });
            },
        });
    };

    useEffect(() => {
        searchRef.current?.focus({ preventScroll: true });
    }, []);

    shortcutBlockRef.current = payOpen || shortcutsBlocked || Boolean(completedSale);
    shortcutHandlersRef.current = {
        onShowShortcuts,
        onOpenCashOps,
        resetEntry,
        addCurrentLine,
        setPayOpen,
        setShowPartnerField,
        cartLength: cart.length,
        qtyRef,
        searchRef,
    };

    usePdvTerminalShortcuts(shortcutBlockRef, shortcutHandlersRef);

    return (
        <div
            ref={panelRef}
            tabIndex={-1}
            className="flex h-full min-h-0 flex-col outline-none"
        >
            {/* Busca */}
            <section className="shrink-0 border-b-2 border-slate-400 bg-white px-4 py-3 shadow-sm">
                <p className="mb-2 flex items-center justify-center gap-2 text-center text-sm font-bold uppercase tracking-widest text-slate-600">
                    <Icon name="barcode" className="text-base" />
                    Localize um produto/serviço abaixo
                </p>
                <div className="relative">
                    <Icon name="magnifying-glass" className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-xl text-slate-400" />
                    <input
                        ref={searchRef}
                        value={search}
                        onChange={(e) => searchProducts(e.target.value)}
                    onKeyDown={async (e) => {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                            if (searchResults.length === 1) {
                                pickProduct(searchResults[0]);
                                return;
                            }
                            const product = await resolveProductFromSearch();
                            if (product) {
                                qtyRef.current?.focus();
                            }
                        }
                    }}
                    placeholder="Digite o código ou o nome"
                    className="block w-full rounded-lg border-2 border-slate-400 bg-white py-4 pl-12 pr-4 text-xl font-medium shadow-inner focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-300"
                />
                </div>
                {searchResults.length > 0 && (
                    <ul className="mt-2 max-h-44 overflow-auto rounded-lg border-2 border-slate-300 bg-white shadow-lg">
                        {searchResults.map((product) => (
                            <li key={product.id}>
                                <button
                                    type="button"
                                    onClick={() => pickProduct(product)}
                                    className="flex w-full justify-between border-b border-slate-100 px-4 py-3 text-left text-base hover:bg-blue-50"
                                >
                                    <span className="font-medium">{product.name} <span className="text-slate-500">({product.sku})</span></span>
                                    <span className="font-bold text-emerald-700">{formatMoney(product.sale_price)}</span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {/* Campos de lançamento */}
            <section className="shrink-0 border-b-2 border-slate-400 bg-slate-200 px-4 py-3">
                <div className="grid grid-cols-2 gap-3 md:grid-cols-6">
                    <PosField label="Código" value={selectedProduct?.sku ?? '—'} readOnly />
                    <PosField label="Quantidade" ref={qtyRef} value={quantity} onChange={setQuantity} type="number" min="0.01" step="0.01" />
                    <PosField label="Valor unitário" value={unitPrice} onChange={setUnitPrice} type="number" min="0" step="0.01" />
                    <PosField
                        label="Desconto"
                        value={discount}
                        onChange={setDiscount}
                        type="number"
                        min="0"
                        step="0.01"
                        suffix={(
                            <div className="mt-1 flex gap-1">
                                <button
                                    type="button"
                                    onClick={() => setDiscountMode('amount')}
                                    className={`flex-1 rounded px-2 py-1 text-xs font-bold ${discountMode === 'amount' ? 'bg-slate-700 text-white' : 'bg-white text-slate-600'}`}
                                >
                                    R$
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setDiscountMode('percent')}
                                    className={`flex-1 rounded px-2 py-1 text-xs font-bold ${discountMode === 'percent' ? 'bg-slate-700 text-white' : 'bg-white text-slate-600'}`}
                                >
                                    %
                                </button>
                            </div>
                        )}
                    />
                    <PosField label="Valor total" value={formatMoney(lineTotal)} readOnly highlight />
                    <div className="flex items-end">
                        <button
                            type="button"
                            onClick={addCurrentLine}
                            className="flex h-[72px] w-full items-center justify-center gap-2 rounded-lg bg-blue-600 text-sm font-black uppercase tracking-wide text-white shadow-md hover:bg-blue-700 active:scale-[0.98]"
                        >
                            <Icon name="cart-plus" />
                            Adicionar produto
                        </button>
                    </div>
                </div>
            </section>

            {/* Cliente / vendedor */}
            <section className="shrink-0 bg-emerald-600 px-4 py-3 text-white shadow-inner">
                <div className="grid gap-3 md:grid-cols-2">
                    {!showPartnerField ? (
                        <button
                            type="button"
                            onClick={() => setShowPartnerField(true)}
                            className="flex items-center gap-3 rounded-lg bg-emerald-700/60 px-4 py-3 text-left font-black uppercase tracking-wide hover:bg-emerald-700"
                        >
                            <Icon name="user" className="text-lg" />
                            {partnerLabel}
                        </button>
                    ) : (
                        <div className="rounded-lg bg-white p-2 text-slate-900">
                            <EntityRelationField
                                relationKey="partner"
                                value={partnerId}
                                onChange={(val) => setPartnerId(val ?? '')}
                                options={partners}
                                allowEmpty
                                placeholder="AO CONSUMIDOR"
                            />
                        </div>
                    )}

                    {salespeople.length > 0 ? (
                        <label className="flex items-center gap-3 rounded-lg bg-white px-3 py-2 text-slate-900">
                            <Icon name="id-badge" className="text-lg text-emerald-700" />
                            <select
                                value={salespersonId}
                                onChange={(e) => setSalespersonId(e.target.value)}
                                className="w-full border-0 bg-transparent text-sm font-bold uppercase tracking-wide focus:ring-0"
                            >
                                <option value="">{requireSalesperson ? 'Selecione o vendedor' : 'Operador do turno'}</option>
                                {salespeople.map((person) => (
                                    <option key={person.id} value={person.id}>{person.name}</option>
                                ))}
                            </select>
                        </label>
                    ) : (
                        <div className="flex items-center gap-3 rounded-lg bg-emerald-700/60 px-4 py-3 text-left font-bold uppercase tracking-wide">
                            <Icon name="id-badge" className="text-lg" />
                            {operatorLabel}
                        </div>
                    )}
                </div>
                {(actionError || (typeof flashError === 'string' ? flashError : null)) && (
                    <p className="mt-3 rounded-lg bg-rose-100 px-3 py-2 text-sm font-semibold text-rose-800">
                        {actionError || flashError}
                    </p>
                )}
            </section>

            {/* Carrinho */}
            <section className="min-h-0 flex-1 overflow-hidden bg-white">
                <div className="grid h-full grid-cols-[1fr_auto] grid-rows-[auto_1fr]">
                    <div className="col-span-2 border-b-2 border-slate-300 bg-slate-700 px-4 py-2 text-xs font-bold uppercase tracking-widest text-white">
                        <span className="inline-flex items-center gap-2">
                            <Icon name="basket-shopping" />
                            Carrinho
                        </span>
                    </div>
                    <div className="col-span-2 min-h-0 overflow-auto">
                        <table className="w-full text-base">
                            <thead className="sticky top-0 bg-slate-100 text-xs uppercase tracking-wide text-slate-600">
                                <tr>
                                    <th className="w-20 px-4 py-3 text-left">Qtd</th>
                                    <th className="px-4 py-3 text-left">Produto</th>
                                    <th className="w-28 px-4 py-3 text-right">Desc.</th>
                                    <th className="w-36 px-4 py-3 text-right">Preço</th>
                                    <th className="w-12 px-2 py-3" />
                                </tr>
                            </thead>
                            <tbody>
                                {cart.length === 0 ? (
                                    <tr>
                                        <td colSpan={5} className="px-4 py-16 text-center text-lg text-slate-400">
                                            <Icon name="cart-shopping" className="mb-3 block text-4xl opacity-40" />
                                            <p>Passe o produto ou digite o código (F2)</p>
                                        </td>
                                    </tr>
                                ) : cart.map((line) => (
                                    <tr key={line.product_id} className="border-t-2 border-slate-100 hover:bg-slate-50">
                                        <td className="px-4 py-3 text-xl font-bold">{line.quantity}</td>
                                        <td className="px-4 py-3">
                                            <p className="font-semibold">{line.name}</p>
                                            {line.sku && <p className="text-xs text-slate-500">{line.sku}</p>}
                                        </td>
                                        <td className="px-4 py-3 text-right text-slate-600">{formatMoney(line.discount)}</td>
                                        <td className="px-4 py-3 text-right text-xl font-black text-slate-900">{formatMoney(line.total)}</td>
                                        <td className="px-2 py-3">
                                            <button
                                                type="button"
                                                onClick={() => removeFromCart(line.product_id)}
                                                className="rounded bg-red-100 px-2 py-1 text-lg font-bold text-red-700 hover:bg-red-200"
                                                aria-label="Remover"
                                            >
                                                ×
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            {/* Barra de ações */}
            <section className="shrink-0 border-t-2 border-slate-400 bg-slate-300 p-3 shadow-[0_-4px_12px_rgba(0,0,0,0.15)]">
                {openSale && (
                    <p className="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-sm font-semibold text-amber-950">
                        {openSale.number} em aberto.
                        {' '}
                        {openSale.rejection
                            ? `NFC-e não autorizada: ${openSale.rejection} Adicione itens, ajuste o pagamento, cancele ou transmita de novo.`
                            : 'A venda só confirma quando a NFC-e for autorizada.'}
                    </p>
                )}
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-[1fr_repeat(4,minmax(0,1fr))]">
                    <div className="flex flex-col items-center justify-center rounded-lg border-2 border-slate-500 bg-white px-4 py-2 lg:items-start">
                        <span className="text-xs font-bold uppercase tracking-widest text-slate-500">Total do pedido</span>
                        <span className="text-4xl font-black leading-none text-slate-900 lg:text-5xl">{formatMoney(cartTotal)}</span>
                    </div>
                    {!openSale && (
                        <PosActionButton icon="pause" label="Aguardar" tone="amber" onClick={holdSale} disabled={cart.length === 0} />
                    )}
                    <PosActionButton
                        icon="ban"
                        label={openSale ? 'Cancelar venda' : 'Cancelar'}
                        tone="red"
                        onClick={openSale ? cancelOpenSale : () => setCart([])}
                        disabled={!openSale && cart.length === 0}
                    />
                    {openSale && (
                        <PosActionButton icon="coins" label="Pagamento" tone="slate" onClick={() => setPayOpen(true)} disabled={cart.length === 0} />
                    )}
                    <PosActionButton
                        icon={openSale ? 'file-invoice' : 'circle-check'}
                        label={openSale ? 'Transmitir NFC-e' : 'Finalizar venda'}
                        tone="green"
                        onClick={openSale ? transmitOpenSale : () => setPayOpen(true)}
                        disabled={cart.length === 0}
                        large
                    />
                    {onOpenCashOps && (
                        <PosActionButton icon="cash-register" label="Caixa" tone="slate" onClick={onOpenCashOps} />
                    )}
                </div>

                {(sessionSummary?.sales ?? []).length > 0 && (
                    <div className="mt-2 flex flex-wrap items-center gap-3 rounded bg-white/70 px-3 py-1.5 text-xs text-slate-600">
                        <span className="font-bold uppercase">Vendas da sessão:</span>
                        {(sessionSummary?.sales ?? []).slice(0, 5).map((sale) => (
                            <span key={sale.id} className="inline-flex items-center gap-1">
                                {sale.number} {formatMoney(sale.total)}
                                <ListRecordLink
                                    onClick={() => openPrintPreview(
                                        absoluteRoute('platform.pdv.sales.receipt', sale.id),
                                        `Recibo — ${sale.number}`,
                                        pdvPrintPreviewOptions,
                                    )}
                                >
                                    recibo
                                </ListRecordLink>
                            </span>
                        ))}
                    </div>
                )}
            </section>

            <PdvPaymentModal
                open={payOpen}
                onClose={() => setPayOpen(false)}
                total={cartTotal}
                cart={cart}
                paymentMethods={paymentMethods}
                onConfirm={finalizeWithPayment}
            />

            {completedSale && (
                <PdvSaleCompleteModal
                    sale={completedSale}
                    emitNfceMode={emitNfceMode}
                    onClose={startNewSale}
                />
            )}
        </div>
    );
}

const PosField = forwardRef(function PosField({
    label,
    value,
    onChange,
    readOnly = false,
    type = 'text',
    min,
    step,
    suffix = null,
    highlight = false,
}, ref) {
    return (
        <div>
            <label className="block text-[11px] font-black uppercase tracking-wider text-slate-600">{label}</label>
            {readOnly ? (
                <div className={`mt-1 flex h-12 items-center rounded-lg border-2 px-3 text-lg font-bold ${highlight ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-300 bg-white text-slate-800'}`}>
                    {value}
                </div>
            ) : (
                <input
                    ref={ref}
                    type={type}
                    min={min}
                    step={step}
                    value={value}
                    onChange={(e) => onChange?.(e.target.value)}
                    className="mt-1 block h-12 w-full rounded-lg border-2 border-slate-300 bg-white px-3 text-lg font-semibold shadow-inner focus:border-blue-500 focus:outline-none"
                />
            )}
            {suffix}
        </div>
    );
});

function PosActionButton({ icon, label, tone, onClick, disabled = false, large = false }) {
    const tones = {
        amber: 'bg-amber-500 hover:bg-amber-600 border-amber-700',
        red: 'bg-red-600 hover:bg-red-700 border-red-800',
        green: 'bg-emerald-600 hover:bg-emerald-700 border-emerald-800',
        slate: 'bg-slate-600 hover:bg-slate-700 border-slate-800',
    };

    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            className={`flex items-center justify-center gap-2 rounded-lg border-b-4 px-3 font-black uppercase tracking-wide text-white shadow-md active:border-b-0 active:translate-y-1 disabled:cursor-not-allowed disabled:opacity-40 ${tones[tone] ?? tones.slate} ${large ? 'py-5 text-lg' : 'py-4 text-sm'}`}
        >
            {icon && <Icon name={icon} className={large ? 'text-xl' : 'text-base'} />}
            {label}
        </button>
    );
}

function round2(value) {
    return Math.round(Number(value) * 100) / 100;
}

export { PDV_TERMINAL_SHORTCUTS as SHORTCUTS };
