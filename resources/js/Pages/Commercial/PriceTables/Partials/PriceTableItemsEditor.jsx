import CurrencyInput from '@/Components/Form/CurrencyInput';
import SearchSelect from '@/Components/Form/SearchSelect';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { inputErrorClasses } from '@/config/formClasses';
import PriceTableItemsImport from '@/Pages/Commercial/PriceTables/Partials/PriceTableItemsImport';
import { getFieldError } from '@/utils/formErrors';
import { normalizePeriodBrackets } from '@/utils/priceTable';
import axios from 'axios';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';

const ROW_HEIGHT = 64;
const OVERSCAN = 8;
const PRODUCT_TRACK = 'minmax(14rem, 18rem)';
const RENTAL_PRICE_TRACK = 'minmax(11rem, 1fr)';
const SALE_PRICE_TRACK = 'minmax(16rem, 22rem)';
const ACTION_TRACK = '2.75rem';

function productLabel(item) {
    if (item.product_label) {
        return item.product_label;
    }

    if (item.product?.name) {
        const sku = item.product?.sku ? ` [${item.product.sku}]` : '';
        return `${item.product.name}${sku}`;
    }

    return item.product_id ? 'Produto selecionado' : '';
}

function productSku(item) {
    return item.product?.sku ?? '';
}

function productName(item) {
    return item.product?.name ?? productLabel(item).replace(/\s*\[.*\]$/, '');
}

async function searchProducts(query) {
    const { data } = await axios.get(route('api.lookup.search', 'products'), {
        params: { q: query, goods_only: 1 },
    });

    return Array.isArray(data) ? data : [];
}

function emptyPeriods(periodBrackets = []) {
    return normalizePeriodBrackets(periodBrackets).map((days) => ({
        up_to_days: days,
        unit_price: '',
    }));
}

function itemFromProduct(option, { purpose = 'sale', periodBrackets = [], unitPrice = '', existingId = null } = {}) {
    const base = {
        id: existingId,
        product_id: option.id,
        product_label: option.label ?? option.name,
        product: {
            name: option.name ?? option.label,
            sku: option.sku ?? null,
            sale_price: option.sale_price ?? null,
        },
        unit_price: unitPrice || option.sale_price || '',
    };

    if (purpose === 'rental') {
        return {
            ...base,
            periods: emptyPeriods(periodBrackets),
            unit_price: '',
        };
    }

    return base;
}

function ProductAddBar({ onAdd, feedback, compact = false }) {
    const addSearchKey = useRef(0);

    const handleSelect = (option) => {
        if (!option?.id) {
            return;
        }

        const added = onAdd(option);
        if (added) {
            addSearchKey.current += 1;
        }
    };

    return (
        <div className={compact
            ? 'flex shrink-0 items-center gap-3'
            : 'rounded-xl border-2 border-dashed border-indigo-200 bg-gradient-to-r from-indigo-50/80 via-white to-violet-50/60 p-4 dark:border-indigo-900/60 dark:from-indigo-950/40 dark:via-gray-950 dark:to-violet-950/20'}>
            {!compact && (
                <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <p className="text-sm font-semibold text-indigo-900 dark:text-indigo-100">
                            Adicionar produto
                        </p>
                        <p className="text-xs text-gray-500 dark:text-gray-400">
                            Busque por SKU ou nome — o produto entra na tabela ao selecionar
                        </p>
                    </div>
                    {feedback && (
                        <span className="rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                            {feedback}
                        </span>
                    )}
                </div>
            )}
            <div className={compact ? 'min-w-0 flex-1' : undefined}>
            <SearchSelect
                key={addSearchKey.current}
                value=""
                options={[]}
                placeholder={compact ? 'Adicionar produto por SKU ou nome...' : 'Ex.: BET-400 ou betoneira...'}
                getOptionLabel={(opt) => opt.label ?? opt.name ?? ''}
                getOptionValue={(opt) => opt.id}
                asyncSearch={searchProducts}
                inputClassName="text-sm"
                onSelectOption={handleSelect}
                onChange={() => {}}
            />
            </div>
            {compact && feedback && (
                <span className="shrink-0 rounded-full bg-amber-100 px-3 py-1 text-xs font-medium text-amber-800 dark:bg-amber-950/50 dark:text-amber-200">
                    {feedback}
                </span>
            )}
        </div>
    );
}

function ProductCell({ item, hasError }) {
    const name = productName(item);
    const sku = productSku(item);

    return (
        <div className={`min-w-0 py-1 ${hasError ? 'rounded-md ring-1 ring-rose-400' : ''}`}>
            <p className="truncate text-sm font-medium text-gray-900 dark:text-gray-100" title={name}>
                {name}
            </p>
            {sku ? (
                <p className="truncate font-mono text-[11px] text-gray-500 dark:text-gray-400" title={sku}>
                    {sku}
                </p>
            ) : null}
        </div>
    );
}

function alignItemPeriods(item, periodBrackets) {
    const bracketDays = normalizePeriodBrackets(periodBrackets);
    const periodMap = Object.fromEntries(
        (item.periods ?? []).map((period) => [Number(period.up_to_days), period.unit_price]),
    );

    return {
        ...item,
        periods: bracketDays.map((days) => ({
            up_to_days: days,
            unit_price: periodMap[days] ?? '',
        })),
    };
}

export default function PriceTableItemsEditor({
    items,
    errors = {},
    onChange,
    purpose = 'sale',
    periodBrackets = [],
    fill = false,
}) {
    const scrollRef = useRef(null);
    const [scrollTop, setScrollTop] = useState(0);
    const [viewportHeight, setViewportHeight] = useState(480);
    const [filter, setFilter] = useState('');
    const [importOpen, setImportOpen] = useState(false);
    const [feedback, setFeedback] = useState('');

    const isRental = purpose === 'rental';
    const brackets = useMemo(() => normalizePeriodBrackets(periodBrackets), [periodBrackets]);

    const existingProductIds = useMemo(
        () => new Set(items.map((item) => String(item.product_id)).filter(Boolean)),
        [items],
    );

    useEffect(() => {
        if (!feedback) {
            return undefined;
        }

        const timer = setTimeout(() => setFeedback(''), 3500);

        return () => clearTimeout(timer);
    }, [feedback]);

    const filteredItems = useMemo(() => {
        const term = filter.trim().toLowerCase();
        if (!term) {
            return items.map((item, index) => ({ item, index }));
        }

        return items
            .map((item, index) => ({ item, index }))
            .filter(({ item }) => {
                const label = productLabel(item).toLowerCase();
                const sku = String(item.product?.sku ?? '').toLowerCase();
                return label.includes(term) || sku.includes(term);
            });
    }, [items, filter]);

    useEffect(() => {
        const node = scrollRef.current;
        if (!node) {
            return undefined;
        }

        const observer = new ResizeObserver(([entry]) => {
            setViewportHeight(entry.contentRect.height || 480);
        });
        observer.observe(node);

        return () => observer.disconnect();
    }, [items.length, filter, brackets.length]);

    // QA2-X-005: a lista é virtualizada (linha de altura fixa), então o erro de cada item aparece num resumo
    // dentro do editor, com o produto e a mensagem, e não só como borda vermelha ou num aviso atrás do overlay.
    const itemErrors = useMemo(() => Object.entries(errors ?? {})
        .map(([key, message]) => {
            const match = key.match(/^items\.(\d+)\./);

            if (!match) {
                return null;
            }

            const index = Number(match[1]);
            const text = Array.isArray(message) ? message[0] : message;

            return { key, index, product: items[index] ? productLabel(items[index]) : `Item ${index + 1}`, text };
        })
        .filter(Boolean)
        .sort((a, b) => a.index - b.index), [errors, items]);

    const totalHeight = filteredItems.length * ROW_HEIGHT;
    const startIndex = Math.max(0, Math.floor(scrollTop / ROW_HEIGHT) - OVERSCAN);
    const visibleCount = Math.ceil(viewportHeight / ROW_HEIGHT) + OVERSCAN * 2;
    const endIndex = Math.min(filteredItems.length, startIndex + visibleCount);
    const visibleRows = filteredItems.slice(startIndex, endIndex);
    const offsetY = startIndex * ROW_HEIGHT;

    const updateItem = useCallback((index, patch) => {
        const next = items.map((row, rowIndex) => (rowIndex === index ? { ...row, ...patch } : row));
        onChange(next);
    }, [items, onChange]);

    const updateItemPeriod = useCallback((index, upToDays, unitPrice) => {
        const item = items[index];
        const periods = (item.periods ?? []).map((period) => (
            Number(period.up_to_days) === Number(upToDays)
                ? { ...period, unit_price: unitPrice }
                : period
        ));

        updateItem(index, { periods });
    }, [items, updateItem]);

    const removeItem = useCallback((index) => {
        onChange(items.filter((_, rowIndex) => rowIndex !== index));
    }, [items, onChange]);

    const addProduct = useCallback((option) => {
        if (existingProductIds.has(String(option.id))) {
            setFeedback('Produto já está na tabela');
            return false;
        }

        if (isRental && brackets.length === 0) {
            setFeedback('Defina ao menos uma faixa de dias antes de adicionar produtos');
            return false;
        }

        onChange([...items, itemFromProduct(option, { purpose, periodBrackets: brackets })]);
        setFeedback('');
        return true;
    }, [brackets, existingProductIds, isRental, items, onChange, periodBrackets, purpose]);

    const priceCount = isRental ? Math.max(brackets.length, 1) : 1;
    const gridTemplate = isRental
        ? `${PRODUCT_TRACK} repeat(${priceCount}, ${RENTAL_PRICE_TRACK}) ${ACTION_TRACK}`
        : `${PRODUCT_TRACK} ${SALE_PRICE_TRACK} ${ACTION_TRACK}`;
    const gridMinWidth = `calc(${14 + priceCount * (isRental ? 11 : 16) + 2.75}rem + ${priceCount + 1} * 1rem)`;

    return (
        <>
            <section className={fill
                ? 'flex min-h-[70vh] min-w-0 flex-col gap-2 lg:h-full lg:min-h-0 lg:overflow-hidden'
                : 'flex min-h-0 flex-1 flex-col gap-3'}>
                <ProductAddBar
                    compact={fill}
                    onAdd={addProduct}
                    feedback={feedback}
                />

                <div className="flex min-h-0 flex-1 flex-col rounded-xl border border-gray-200 bg-white/70 dark:border-gray-800 dark:bg-gray-950/40">
                    <div className="flex shrink-0 flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-4 py-3 dark:border-gray-800">
                        <div>
                            <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-100">Itens lançados</h3>
                            <p className="text-xs text-gray-500 dark:text-gray-400">
                                {items.length.toLocaleString('pt-BR')} produto(s)
                                {filter.trim() ? ` · ${filteredItems.length.toLocaleString('pt-BR')} no filtro` : ''}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            <TextInput
                                className="w-52"
                                value={filter}
                                placeholder="Filtrar lançados..."
                                onChange={(e) => setFilter(e.target.value)}
                            />
                            {!isRental && (
                                <SecondaryButton type="button" icon="fa-file-import" onClick={() => setImportOpen(true)}>
                                    Importar CSV
                                </SecondaryButton>
                            )}
                        </div>
                    </div>

                    {itemErrors.length > 0 && (
                        <div
                            role="alert"
                            data-price-table-item-errors="true"
                            className="shrink-0 border-b border-rose-200 bg-rose-50 px-4 py-2 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200"
                        >
                            <ul className="space-y-0.5">
                                {itemErrors.slice(0, 5).map((entry) => (
                                    <li key={entry.key}>
                                        <i className="fa-solid fa-circle-exclamation mr-1" aria-hidden />
                                        <span className="font-medium">{entry.product}:</span> {entry.text}
                                    </li>
                                ))}
                            </ul>
                            {itemErrors.length > 5 && (
                                <p className="mt-1">Mais {itemErrors.length - 5} erro(s) nos itens.</p>
                            )}
                        </div>
                    )}

                    <div
                        ref={scrollRef}
                        className="min-h-0 flex-1 overflow-auto"
                        onScroll={(event) => setScrollTop(event.currentTarget.scrollTop)}
                    >
                        <div style={{ minWidth: gridMinWidth }}>
                            <div
                                className="sticky top-0 z-10 grid gap-4 border-b border-gray-100 bg-gray-50 px-4 py-2.5 text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-400"
                                style={{ gridTemplateColumns: gridTemplate }}
                            >
                                <span>Produto</span>
                                {isRental
                                    ? brackets.map((days) => (
                                        <span key={days} className="pr-3 text-right">Até {days} dias</span>
                                    ))
                                    : <span className="pr-3 text-right">Preço</span>}
                                <span className="sr-only">Ações</span>
                            </div>

                            {items.length === 0 ? (
                                <div className="flex flex-col items-center justify-center gap-2 px-4 py-16 text-center text-sm text-gray-400">
                                    <p>Nenhum preço configurado ainda.</p>
                                    <p className="text-xs">
                                        {isRental
                                            ? 'Defina as faixas de dias e use a busca acima para adicionar produtos.'
                                            : 'Use a busca acima ou importe um CSV com SKU e preços.'}
                                    </p>
                                </div>
                            ) : filteredItems.length === 0 ? (
                                <div className="flex items-center justify-center px-4 py-16 text-center text-sm text-gray-400">
                                    Nenhum item corresponde ao filtro.
                                </div>
                            ) : isRental && brackets.length === 0 ? (
                                <div className="flex items-center justify-center px-4 py-16 text-center text-sm text-gray-400">
                                    Informe ao menos uma faixa de dias para lançar preços de locação.
                                </div>
                            ) : (
                                <div style={{ height: totalHeight, position: 'relative' }}>
                                    <div
                                        style={{
                                            transform: `translateY(${offsetY}px)`,
                                            position: 'absolute',
                                            insetInline: 0,
                                            top: 0,
                                        }}
                                    >
                                        {visibleRows.map(({ item, index: sourceIndex }) => {
                                            const alignedItem = isRental
                                                ? alignItemPeriods(item, brackets)
                                                : item;

                                            return (
                                                <div
                                                    key={item.id ?? `row-${sourceIndex}-${item.product_id}`}
                                                    className="grid items-center gap-4 border-b border-gray-100 px-4 dark:border-gray-800/80"
                                                    style={{ gridTemplateColumns: gridTemplate, height: ROW_HEIGHT }}
                                                >
                                                    <ProductCell
                                                        item={alignedItem}
                                                        hasError={Boolean(getFieldError(errors, `items.${sourceIndex}.product_id`))}
                                                    />
                                                    {isRental
                                                        ? brackets.map((days) => {
                                                            const period = (alignedItem.periods ?? []).find(
                                                                (entry) => Number(entry.up_to_days) === days,
                                                            );

                                                            return (
                                                                <CurrencyInput
                                                                    key={days}
                                                                    size="lg"
                                                                    className={getFieldError(errors, `items.${sourceIndex}.periods`) ? inputErrorClasses : ''}
                                                                    value={period?.unit_price ?? ''}
                                                                    aria-label={`Preço até ${days} dias`}
                                                                    onChange={(e) => updateItemPeriod(sourceIndex, days, e.target.value)}
                                                                />
                                                            );
                                                        })
                                                        : (
                                                            <CurrencyInput
                                                                size="lg"
                                                                className={getFieldError(errors, `items.${sourceIndex}.unit_price`) ? inputErrorClasses : ''}
                                                                title={getFieldError(errors, `items.${sourceIndex}.unit_price`) || undefined}
                                                                value={alignedItem.unit_price}
                                                                aria-label="Preço"
                                                                onChange={(e) => updateItem(sourceIndex, { unit_price: e.target.value })}
                                                            />
                                                        )}
                                                    <button
                                                        type="button"
                                                        onClick={() => removeItem(sourceIndex)}
                                                        className="inline-flex h-10 w-10 items-center justify-center rounded-md text-gray-400 hover:bg-rose-50 hover:text-rose-600 dark:hover:bg-rose-950/40"
                                                        aria-label="Remover item"
                                                    >
                                                        <i className="fa-solid fa-xmark" aria-hidden />
                                                    </button>
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </section>

            {!isRental && (
                <PriceTableItemsImport
                    show={importOpen}
                    items={items}
                    onClose={() => setImportOpen(false)}
                    onImport={(nextItems) => {
                        onChange(nextItems);
                        setImportOpen(false);
                    }}
                />
            )}
        </>
    );
}

export { alignItemPeriods, emptyPeriods, itemFromProduct };
