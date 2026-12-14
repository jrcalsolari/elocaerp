import CurrencyInput from '@/Components/Form/CurrencyInput';
import { toCalendarDateInput } from '@/utils/datetime';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import SearchSelect from '@/Components/Form/SearchSelect';
import Select from '@/Components/Form/Select';
import FormSection from '@/Components/FormSection';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import SaleReturnSummaryPanel from '@/Pages/Operation/Returns/Partials/SaleReturnSummaryPanel';
import SaleSearchPicker from '@/Pages/Operation/Returns/Partials/SaleSearchPicker';
import { textareaClasses } from '@/config/formClasses';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import axios from 'axios';
import { useForm } from '@inertiajs/react';
import { useEffect, useId, useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

async function searchProducts(query) {
    const { data } = await axios.get(route('api.lookup.search', 'products'), {
        params: { q: query, goods_only: 1 },
    });

    return Array.isArray(data) ? data : [];
}

function lineTotal(quantity, unitPrice, discount = 0) {
    return Math.max(0, (Number(quantity || 0) * Number(unitPrice || 0)) - Number(discount || 0));
}

export function SaleReturnCreateForm({
    warehouses = [],
    paymentMethods = [],
    saleSearchTqlSchema = [],
    saleSearchFieldLabels = {},
    saleSearchFilters = {},
    prefillSaleId = null,
    prefillSale = null,
    pdvSession = null,
    relationKey = null,
    onCancel,
    cancelHref,
    onSuccess,
}) {
    const formId = useId();
    const [loadedSale, setLoadedSale] = useState(null);
    const [lookupError, setLookupError] = useState('');
    const [lookupLoading, setLookupLoading] = useState(false);
    const [showPicker, setShowPicker] = useState(!prefillSaleId && !prefillSale?.id);
    const [summaryOpen, setSummaryOpen] = useState(false);

    const form = useForm({
        source_sale_id: prefillSaleId ?? '',
        // QA2-FIN-012: devolução aberta pelo PDV fica no caixa aberto (o reembolso em dinheiro sai da gaveta).
        pdv_session_id: pdvSession?.id ?? null,
        is_exchange: false,
        warehouse_id: warehouses[0]?.id ?? '',
        issue_date: toCalendarDateInput(),
        notes: '',
        items: [],
        exchange_items: [],
        refund_amount: 0,
        payment_terms: 'cash',
        payment_method: paymentMethods[0]?.name ?? '',
        installments: [],
    });

    const { data, setData, processing, errors } = form;

    /*
     * QA2-FIN-012 (R12): o modal abre antes de o reload trazer o caixa do PDV (o `useForm` guarda só o valor
     * inicial, nulo). O caixa que chega depois entra no envio, e o estorno sugere Dinheiro (venda de balcão).
     */
    useEffect(() => {
        const sessionId = pdvSession?.id ?? null;

        form.setData((current) => {
            if (current.pdv_session_id === sessionId) {
                return current;
            }

            const cash = sessionId
                ? paymentMethods.find((method) => /dinheiro/i.test(method?.name ?? ''))
                : null;

            return {
                ...current,
                pdv_session_id: sessionId,
                ...(cash ? { payment_method: cash.name } : {}),
            };
        });
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pdvSession?.id]);

    const applyLoadedSale = (sale) => {
        const returnableItems = (sale.items ?? []).filter((item) => item.available_quantity > 0);

        if (returnableItems.length === 0) {
            setLookupError('Esta venda não possui saldo disponível para devolução.');
            setLoadedSale(null);
            setData('source_sale_id', '');
            setData('items', []);
            setShowPicker(true);
            return;
        }

        setLoadedSale(sale);
        setLookupError('');
        setShowPicker(false);
        setData('source_sale_id', sale.id);
        setData('warehouse_id', sale.warehouse_id ?? data.warehouse_id);
        setData('items', returnableItems.map((item) => ({
            sale_item_id: item.sale_item_id,
            product_id: item.product_id,
            product_name: item.product_name,
            sold_quantity: item.sold_quantity,
            available_quantity: item.available_quantity,
            quantity: item.available_quantity,
            unit_price: item.unit_price,
            discount: 0,
        })));
    };

    const loadSaleById = async (saleId) => {
        if (!saleId) {
            return;
        }

        setLookupLoading(true);
        setLookupError('');

        try {
            const { data: payload } = await axios.get(route('operation.returns.lookup-sale'), {
                params: { id: saleId },
            });

            if (!payload?.found || !payload?.sale) {
                setLookupError('Venda não encontrada.');
                return;
            }

            applyLoadedSale(payload.sale);
        } catch (error) {
            setLookupError(error?.response?.status === 404
                ? 'Venda sem saída de estoque para devolver: só vendas aprovadas com baixa do estoque ou finalizadas podem ser devolvidas.'
                : 'Não foi possível carregar a venda.');
        } finally {
            setLookupLoading(false);
        }
    };

    useEffect(() => {
        if (prefillSale?.id) {
            loadSaleById(prefillSale.id);
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [prefillSale?.id]);

    const returnTotal = useMemo(
        () => data.items.reduce((sum, item) => sum + lineTotal(item.quantity, item.unit_price, item.discount), 0),
        [data.items],
    );

    const exchangeTotal = useMemo(
        () => data.exchange_items.reduce((sum, item) => sum + lineTotal(item.quantity, item.unit_price, item.discount), 0),
        [data.exchange_items],
    );

    const difference = useMemo(() => Math.round((returnTotal - exchangeTotal) * 100) / 100, [returnTotal, exchangeTotal]);
    // QA2-FIN-008: o crédito do cliente abate primeiro o saldo em aberto dos títulos a receber da venda.
    const openReceivable = Number(loadedSale?.open_receivable ?? 0);
    const abatement = useMemo(
        () => Math.round(Math.min(Math.max(difference, 0), openReceivable) * 100) / 100,
        [difference, openReceivable],
    );
    const refundable = useMemo(
        () => Math.round(Math.max(0, difference - abatement) * 100) / 100,
        [difference, abatement],
    );

    const returnLines = useMemo(
        () => data.items.map((item) => ({
            name: item.product_name,
            amount: lineTotal(item.quantity, item.unit_price, item.discount),
        })),
        [data.items],
    );

    const exchangeLines = useMemo(
        () => data.exchange_items.map((item) => ({
            name: item.product_name,
            amount: lineTotal(item.quantity, item.unit_price, item.discount),
        })),
        [data.exchange_items],
    );

    const summary = (
        <SaleReturnSummaryPanel
            sale={loadedSale}
            isExchange={data.is_exchange}
            returnLines={returnLines}
            exchangeLines={exchangeLines}
            returnTotal={returnTotal}
            exchangeTotal={exchangeTotal}
            refundAmount={data.refund_amount}
            abatement={abatement}
            refundable={refundable}
        />
    );

    useEffect(() => {
        if (Math.abs(Number(data.refund_amount ?? 0) - refundable) > 0.009) {
            setData('refund_amount', refundable > 0 ? refundable : 0);
        }

        if (refundable <= 0) {
            if (data.installments.length > 0) {
                setData('installments', []);
            }

            return;
        }

        if (data.payment_terms === 'installments') {
            return;
        }

        const current = data.installments[0];
        const synced = {
            due_date: data.issue_date,
            amount: refundable,
            payment_method: data.payment_method,
            notes: current?.notes ?? '',
        };

        if (
            data.installments.length !== 1
            || Math.abs(Number(current?.amount ?? 0) - refundable) > 0.009
            || current?.payment_method !== data.payment_method
            || current?.due_date !== data.issue_date
        ) {
            setData('installments', [synced]);
        }
    // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [refundable, data.payment_method, data.issue_date, data.payment_terms]);

    const updateReturnItem = (index, field, value) => {
        const items = [...data.items];
        items[index] = { ...items[index], [field]: value };
        setData('items', items);
    };

    const updateExchangeItem = (index, field, value) => {
        const items = [...data.exchange_items];
        items[index] = { ...items[index], [field]: value };
        setData('exchange_items', items);
    };

    const removeExchangeItem = (index) => {
        setData('exchange_items', data.exchange_items.filter((_, i) => i !== index));
    };

    const addExchangeItem = (option) => {
        if (!option?.id) {
            return;
        }

        setData('exchange_items', [
            ...data.exchange_items,
            {
                product_id: option.id,
                product_name: option.label ?? option.name,
                quantity: 1,
                unit_price: option.sale_price ?? 0,
                discount: 0,
                description: '',
            },
        ]);
    };

    const handleSelectSale = (saleRow) => {
        loadSaleById(saleRow.id);
    };

    const handleChangeSale = () => {
        setShowPicker(true);
        setLoadedSale(null);
        setLookupError('');
        setData('source_sale_id', '');
        setData('items', []);
        setData('exchange_items', []);
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);
        form.post(route('operation.returns.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const submitLabel = data.is_exchange ? 'Trocar' : 'Devolver';

    if (showPicker) {
        return (
            <div className="flex min-h-0 flex-1 flex-col">
                <SaleSearchPicker
                    fullscreen
                    tqlSchema={saleSearchTqlSchema}
                    fieldLabels={saleSearchFieldLabels}
                    initialFilters={saleSearchFilters}
                    selectedSaleId={loadedSale?.id ?? null}
                    onSelect={handleSelectSale}
                />
                {lookupLoading && <p className="mt-3 text-sm text-gray-500">Carregando venda…</p>}
                {lookupError && <p className="mt-3 text-sm text-red-600">{lookupError}</p>}
            </div>
        );
    }

    return (
        <form id={formId} onSubmit={submit}>
            <div className="sticky top-0 z-10 mb-4 lg:hidden">
                <div className="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900">
                    <button
                        type="button"
                        className="flex w-full items-center justify-between gap-3 px-4 py-3 text-left"
                        aria-expanded={summaryOpen}
                        onClick={() => setSummaryOpen((open) => !open)}
                    >
                        <span className="text-sm text-gray-600 dark:text-gray-300">
                            {loadedSale?.number ?? 'Devolução'}
                        </span>
                        <span className="flex items-center gap-2">
                            <span className="text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                                {formatMoney(data.is_exchange ? Math.abs(difference) : returnTotal)}
                            </span>
                            <i className={`fa-solid fa-chevron-${summaryOpen ? 'up' : 'down'} text-xs text-gray-400`} aria-hidden />
                        </span>
                    </button>
                    {summaryOpen && <div className="border-t border-gray-100 dark:border-gray-800">{summary}</div>}
                </div>
            </div>

            <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_320px]">
                <div className="space-y-4">
                    <FormSection
                        title="Venda de origem"
                        icon="receipt"
                        description="Documento comercial que originou esta devolução ou troca."
                        collapsible={false}
                    >
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <dl className="grid gap-3 text-sm sm:grid-cols-3">
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Venda</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{loadedSale?.number ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Cliente</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{loadedSale?.customer?.name ?? '—'}</dd>
                                </div>
                                <div>
                                    <dt className="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">Total da venda</dt>
                                    <dd className="mt-0.5 font-medium text-gray-900 dark:text-gray-100">{formatMoney(loadedSale?.total)}</dd>
                                </div>
                            </dl>
                            <SecondaryButton type="button" onClick={handleChangeSale}>
                                Trocar venda
                            </SecondaryButton>
                        </div>
                        <FormGrid className="mt-4">
                            <FormField label="Tipo" span={4}>
                                <Select
                                    value={data.is_exchange ? 'exchange' : 'return'}
                                    onChange={(e) => {
                                        const isExchange = e.target.value === 'exchange';
                                        setData('is_exchange', isExchange);
                                        if (!isExchange) {
                                            setData('exchange_items', []);
                                        }
                                    }}
                                >
                                    <option value="return">Devolução (DE)</option>
                                    <option value="exchange">Troca (TR)</option>
                                </Select>
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection title="Dados gerais" icon="file-signature" collapsible={false}>
                        <FormGrid>
                            <FormField label="Depósito" span={4}>
                                <EntityRelationField
                                    relationKey="warehouse"
                                    value={data.warehouse_id ?? ''}
                                    onChange={(val) => setData('warehouse_id', val || null)}
                                    options={warehouses}
                                />
                            </FormField>
                            <FormField label="Data" span={4}>
                                <TextInput type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                            </FormField>
                            <FormField label="Observações" span={12}>
                                <textarea value={data.notes} onChange={(e) => setData('notes', e.target.value)} rows={2} className={textareaClasses} />
                            </FormField>
                        </FormGrid>
                    </FormSection>

                    <FormSection
                        title="Produtos devolvidos"
                        icon="rotate-left"
                        description="Informe as quantidades a devolver para o estoque."
                        collapsible={false}
                    >
                        <ReturnItemsTable items={data.items} onChange={updateReturnItem} />
                        <p className="mt-4 text-right text-sm font-semibold tabular-nums text-gray-800 dark:text-gray-100">
                            Total da devolução: {formatMoney(returnTotal)}
                        </p>
                    </FormSection>

                    {data.is_exchange && (
                        <FormSection
                            title="Produtos da troca"
                            icon="right-left"
                            description="Itens entregues ao cliente em substituição."
                            collapsible={false}
                        >
                            <ExchangeItemsTable
                                items={data.exchange_items}
                                onChange={updateExchangeItem}
                                onRemove={removeExchangeItem}
                                onAdd={addExchangeItem}
                            />
                            <p className="mt-4 text-right text-sm font-semibold tabular-nums text-gray-800 dark:text-gray-100">
                                Total da troca: {formatMoney(exchangeTotal)}
                            </p>
                        </FormSection>
                    )}

                    {loadedSale?.authorized_nfe ? (
                        <div role="note" className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">
                            A venda {loadedSale.number} tem a NF-e {loadedSale.authorized_nfe.number ?? ''} autorizada. A mercadoria devolvida precisa
                            da NF-e de devolução (entrada, finalidade 4, referenciando a chave da NF-e da venda), emitida pela empresa ou recebida do cliente.
                            O sistema ainda não emite a NF-e de devolução: emita-a no emissor fiscal e guarde a chave nas observações.
                        </div>
                    ) : null}

                    {abatement > 0 && (
                        <FormSection
                            title="Abatimento no a receber"
                            icon="file-invoice-dollar"
                            description={`Saldo em aberto da venda: ${formatMoney(openReceivable)}`}
                            collapsible={false}
                        >
                            <p className="text-sm text-gray-700 dark:text-gray-200">
                                {formatMoney(abatement)} da devolução abatem os títulos a receber em aberto da venda, das parcelas mais distantes para as mais próximas.
                                {refundable > 0
                                    ? ` Só o excedente (${formatMoney(refundable)}, que o cliente já pagou) é devolvido a ele.`
                                    : ' Nada é devolvido ao cliente: ele ainda não pagou esse valor.'}
                            </p>
                        </FormSection>
                    )}

                    {refundable > 0 && (
                        <FormSection
                            title="Estorno de pagamento"
                            icon="money-bill-transfer"
                            tone="amber"
                            description={`Valor a devolver ao cliente: ${formatMoney(refundable)}`}
                            collapsible={false}
                        >
                            <FormGrid>
                                <FormField label="Condição" span={4}>
                                    <Select value={data.payment_terms} onChange={(e) => setData('payment_terms', e.target.value)}>
                                        <option value="cash">À vista</option>
                                        <option value="installments">Parcelado</option>
                                    </Select>
                                </FormField>
                                <FormField label="Forma de pagamento" span={4}>
                                    <Select value={data.payment_method} onChange={(e) => setData('payment_method', e.target.value)}>
                                        {paymentMethods.map((method) => (
                                            <option key={method.id} value={method.name}>{method.name}</option>
                                        ))}
                                    </Select>
                                </FormField>
                                <FormField label="Valor estorno" span={4}>
                                    <CurrencyInput value={data.refund_amount} onChange={(e) => setData('refund_amount', e.target.value)} />
                                </FormField>
                            </FormGrid>
                            {pdvSession && (
                                <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
                                    Devolução pelo PDV: o estorno em dinheiro sai do {pdvSession.label} e entra nos reembolsos do caixa.
                                </p>
                            )}
                            {errors.payment_method && <p className="mt-2 text-sm text-red-600">{errors.payment_method}</p>}
                            {errors.refund_amount && <p className="mt-2 text-sm text-red-600">{errors.refund_amount}</p>}
                        </FormSection>
                    )}
                </div>

                <aside className="hidden lg:sticky lg:top-4 lg:block lg:self-start">
                    {summary}
                </aside>
            </div>

            <FormActions
                formId={formId}
                processing={processing || !loadedSale || data.items.length === 0}
                submitLabel={submitLabel}
                onCancel={onCancel}
                cancelHref={cancelHref}
            />
        </form>
    );
}

function ReturnItemsTable({ items, onChange }) {
    if (items.length === 0) {
        return (
            <p className="rounded-lg border border-dashed border-gray-200 px-3 py-6 text-center text-sm text-gray-400 dark:border-gray-700">
                Nenhum item disponível para devolução
            </p>
        );
    }

    return (
        <div className="space-y-3">
            <div className="hidden gap-3 px-1 text-[11px] font-medium uppercase tracking-wide text-gray-400 md:grid md:grid-cols-[minmax(0,1fr)_4.5rem_5rem_5.5rem_8rem_6.5rem]">
                <span>Produto</span>
                <span>Saldo</span>
                <span>Qtd</span>
                <span>Preço</span>
                <span>Desconto</span>
                <span className="text-right">Total</span>
            </div>
            {items.map((item, index) => (
                <div
                    key={item.sale_item_id ?? index}
                    className="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-[minmax(0,1fr)_4.5rem_5rem_5.5rem_8rem_6.5rem] md:items-center md:border-0 md:p-0 dark:border-gray-800"
                >
                    <div>
                        <p className="text-sm font-medium text-gray-800 dark:text-gray-100">{item.product_name}</p>
                        <p className="text-xs text-gray-500">Vendido: {item.sold_quantity}</p>
                    </div>
                    <div className="flex items-center md:justify-start">
                        <span className="mr-2 text-[11px] uppercase text-gray-400 md:hidden">Saldo</span>
                        <span className="text-xs tabular-nums text-gray-600 dark:text-gray-300">{item.available_quantity}</span>
                    </div>
                    <TextInput
                        type="number"
                        step="0.0001"
                        min="0"
                        max={item.available_quantity}
                        className="block w-full"
                        value={item.quantity}
                        aria-label="Quantidade devolvida"
                        onChange={(e) => onChange(index, 'quantity', e.target.value)}
                    />
                    <CurrencyInput value={item.unit_price} onChange={() => {}} readOnly aria-label="Preço unitário" />
                    <CurrencyInput value={item.discount} onChange={(e) => onChange(index, 'discount', e.target.value)} aria-label="Desconto" />
                    <p className="text-right text-sm font-medium tabular-nums text-gray-800 dark:text-gray-100">
                        {formatMoney(lineTotal(item.quantity, item.unit_price, item.discount))}
                    </p>
                </div>
            ))}
        </div>
    );
}

function ExchangeItemsTable({ items, onChange, onRemove, onAdd }) {
    return (
        <div>
            {items.length === 0 ? (
                <p className="rounded-lg border border-dashed border-gray-200 px-3 py-6 text-center text-sm text-gray-400 dark:border-gray-700">
                    Nenhum produto na troca
                </p>
            ) : (
                <div className="space-y-3">
                    <div className="hidden gap-3 px-1 text-[11px] font-medium uppercase tracking-wide text-gray-400 md:grid md:grid-cols-[minmax(0,1fr)_5rem_5.5rem_8rem_6.5rem_2rem]">
                        <span>Produto</span>
                        <span>Qtd</span>
                        <span>Preço</span>
                        <span>Desconto</span>
                        <span className="text-right">Total</span>
                        <span />
                    </div>
                    {items.map((item, index) => (
                        <div
                            key={`${item.product_id}-${index}`}
                            className="grid gap-3 rounded-lg border border-gray-100 p-3 md:grid-cols-[minmax(0,1fr)_5rem_5.5rem_8rem_6.5rem_2rem] md:items-center md:border-0 md:p-0 dark:border-gray-800"
                        >
                            <p className="text-sm font-medium text-gray-800 dark:text-gray-100">{item.product_name}</p>
                            <TextInput
                                type="number"
                                step="0.0001"
                                min="0.0001"
                                className="block w-full"
                                value={item.quantity}
                                aria-label="Quantidade"
                                onChange={(e) => onChange(index, 'quantity', e.target.value)}
                            />
                            <CurrencyInput value={item.unit_price} onChange={(e) => onChange(index, 'unit_price', e.target.value)} aria-label="Preço unitário" />
                            <CurrencyInput value={item.discount} onChange={(e) => onChange(index, 'discount', e.target.value)} aria-label="Desconto" />
                            <p className="text-right text-sm font-medium tabular-nums text-gray-800 dark:text-gray-100">
                                {formatMoney(lineTotal(item.quantity, item.unit_price, item.discount))}
                            </p>
                            <button
                                type="button"
                                onClick={() => onRemove(index)}
                                className="inline-flex h-9 w-8 items-center justify-center rounded-md text-gray-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                aria-label="Remover item"
                            >
                                <i className="fa-solid fa-xmark" aria-hidden />
                            </button>
                        </div>
                    ))}
                </div>
            )}

            <div className="mt-4">
                <SearchSelect
                    value=""
                    options={[]}
                    placeholder="Buscar produto por nome ou SKU"
                    asyncSearch={searchProducts}
                    getOptionLabel={(opt) => opt.label ?? opt.name ?? ''}
                    getOptionValue={(opt) => opt.id}
                    onSelectOption={onAdd}
                    onChange={() => {}}
                />
            </div>
        </div>
    );
}
