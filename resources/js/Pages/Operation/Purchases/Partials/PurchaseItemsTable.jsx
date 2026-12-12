import CurrencyInput from '@/Components/Form/CurrencyInput';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import Select from '@/Components/Form/Select';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import PurchaseItemFiscalDrawer from '@/Pages/Operation/Purchases/Partials/PurchaseItemFiscalDrawer';
import { getFieldError } from '@/utils/formErrors';
import {
    lineSubtotal,
    lineTaxTotalFromFormItem,
    mapFiscalItemFromDocument,
} from '@/utils/purchaseFiscal';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

function TaxChip({ amount }) {
    const value = Number(amount) || 0;

    if (value <= 0) {
        return (
            <span className="inline-flex rounded-md bg-gray-100 px-2 py-0.5 text-xs tabular-nums text-gray-400 dark:bg-gray-800">
                —
            </span>
        );
    }

    return (
        <span className="inline-flex rounded-md bg-indigo-50 px-2 py-0.5 text-xs font-medium tabular-nums text-indigo-700 dark:bg-indigo-950/40 dark:text-indigo-300">
            {formatMoney(value)}
        </span>
    );
}

function resolveFiscalForItem(item, index, fiscalItems = []) {
    if (item.fiscal) {
        return item.fiscal;
    }

    const fiscalItem = fiscalItems.find((entry) => String(entry.product_id) === String(item.product_id))
        ?? fiscalItems[index];

    return fiscalItem ? mapFiscalItemFromDocument(fiscalItem) : null;
}

export function mergePurchaseShowItems(items = [], fiscalItems = []) {
    return items
        .filter((item) => !item.is_service && !item.product?.is_service)
        .map((item, index) => ({
            ...item,
            fiscal: resolveFiscalForItem(item, index, fiscalItems),
        }));
}

export default function PurchaseItemsTable({
    items = [],
    catalog = [],
    fiscalItems = [],
    cfopCodes = [],
    taxSituationCodes = {},
    errors = {},
    readOnly = false,
    showStock = false,
    warehouseId = '',
    stockPositions = {},
    onAdd,
    onRemove,
    onChange,
    onProductChange,
    onFiscalApply,
}) {
    const [drawerIndex, setDrawerIndex] = useState(null);

    const rows = useMemo(
        () => items.map((item, index) => ({
            ...item,
            fiscal: resolveFiscalForItem(item, index, fiscalItems),
        })),
        [items, fiscalItems],
    );

    const drawerItem = drawerIndex != null ? rows[drawerIndex] : null;
    const drawerProduct = drawerItem
        ? catalog.find((entry) => String(entry.id) === String(drawerItem.product_id))
        : null;

    const patchItem = (index, patch) => {
        const next = [...items];
        next[index] = { ...next[index], ...patch };
        onChange?.(next);
    };

    const patchFiscalInline = (index, patch) => {
        const current = rows[index]?.fiscal ?? {};
        patchItem(index, { fiscal: { ...current, ...patch } });
    };

    const handleFiscalApply = (index, fiscal) => {
        patchItem(index, { fiscal });
        onFiscalApply?.(index, fiscal);
    };

    const openDrawer = (index) => setDrawerIndex(index);
    const closeDrawer = () => setDrawerIndex(null);

    if (rows.length === 0) {
        return (
            <div className="rounded-lg border border-dashed border-gray-300 p-6 text-center dark:border-gray-700">
                <p className="text-sm text-gray-500">Nenhum produto na compra.</p>
                {!readOnly && onAdd && (
                    <SecondaryButton type="button" className="mt-3" onClick={onAdd}>
                        Adicionar produto
                    </SecondaryButton>
                )}
            </div>
        );
    }

    return (
        <>
            <div className="mb-3 flex items-center justify-between">
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    {readOnly
                        ? 'Clique na linha para ver impostos.'
                        : 'Clique na linha ou no ícone para editar impostos.'}
                </p>
                {!readOnly && onAdd && (
                    <SecondaryButton type="button" icon="plus" onClick={onAdd}>
                        Adicionar produto
                    </SecondaryButton>
                )}
            </div>

            <div className="overflow-x-auto">
                <table className="min-w-full text-sm">
                    <thead>
                        <tr className="border-b border-gray-200 text-left text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700">
                            <th className="min-w-[12rem] py-2 pr-3">Produto</th>
                            <th className="py-2 pr-3 text-right">Qtd.</th>
                            <th className="py-2 pr-3 text-right">Unitário</th>
                            <th className="py-2 pr-3 text-right">Total</th>
                            <th className="py-2 pr-3">CFOP</th>
                            <th className="py-2 pr-3">CST</th>
                            <th className="py-2 pr-3 text-right">Impostos</th>
                            <th className="py-2 w-10" />
                        </tr>
                    </thead>
                    <tbody>
                        {rows.map((item, index) => {
                            const total = lineSubtotal(item);
                            const taxTotal = lineTaxTotalFromFormItem(item);
                            const fiscal = item.fiscal ?? {};
                            const cfopLabel = fiscal.cfop
                                ? (cfopCodes.find((entry) => entry.code === fiscal.cfop)?.code ?? fiscal.cfop)
                                : '—';
                            const cstLabel = fiscal.cst_icms || '—';

                            return (
                                <tr
                                    key={`purchase-row-${index}`}
                                    className={`border-b border-gray-100 dark:border-gray-800 ${
                                        !readOnly ? 'cursor-pointer hover:bg-gray-50/80 dark:hover:bg-gray-950/30' : ''
                                    }`}
                                    onClick={() => openDrawer(index)}
                                >
                                    <td className="py-2.5 pr-3 align-top" onClick={(event) => event.stopPropagation()}>
                                        {readOnly ? (
                                            <div>
                                                <p className="font-medium text-gray-800 dark:text-gray-100">
                                                    {catalog.find((entry) => String(entry.id) === String(item.product_id))?.name
                                                        ?? item.product?.name
                                                        ?? item.description
                                                        ?? 'Item'}
                                                </p>
                                                {item.product?.sku && (
                                                    <p className="text-xs text-gray-500">{item.product.sku}</p>
                                                )}
                                            </div>
                                        ) : (
                                            <EntityRelationField
                                                relationKey="product"
                                                value={item.product_id ?? ''}
                                                onChange={(val) => {
                                                    onProductChange?.(index, val);
                                                }}
                                                options={catalog}
                                                hasError={Boolean(getFieldError(errors, `items.${index}.product_id`))}
                                            />
                                        )}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top text-right">
                                        {readOnly ? (
                                            <span className="tabular-nums">{item.quantity}</span>
                                        ) : (
                                            <TextInput
                                                type="number"
                                                step="0.0001"
                                                min="0.0001"
                                                className="block w-20 text-right"
                                                value={item.quantity ?? ''}
                                                onChange={(e) => patchItem(index, { quantity: e.target.value })}
                                                onClick={(event) => event.stopPropagation()}
                                            />
                                        )}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top text-right">
                                        {readOnly ? (
                                            <span className="tabular-nums">{formatMoney(item.unit_price)}</span>
                                        ) : (
                                            <CurrencyInput
                                                className="block w-28 text-right"
                                                value={item.unit_price ?? ''}
                                                onChange={(e) => patchItem(index, { unit_price: e.target.value })}
                                                onClick={(event) => event.stopPropagation()}
                                            />
                                        )}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top text-right tabular-nums font-medium">
                                        {formatMoney(total)}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top" onClick={(event) => event.stopPropagation()}>
                                        {readOnly ? (
                                            <span className="text-gray-700 dark:text-gray-200">{cfopLabel}</span>
                                        ) : (
                                            <Select
                                                value={fiscal.cfop ?? ''}
                                                onChange={(e) => patchFiscalInline(index, { cfop: e.target.value })}
                                                allowEmpty
                                                className="min-w-[5.5rem]"
                                            >
                                                {cfopCodes.map((entry) => (
                                                    <option key={entry.code} value={entry.code}>
                                                        {entry.code}
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top" onClick={(event) => event.stopPropagation()}>
                                        {readOnly ? (
                                            <span className="text-gray-700 dark:text-gray-200">{cstLabel}</span>
                                        ) : (
                                            <Select
                                                value={fiscal.cst_icms ?? ''}
                                                onChange={(e) => patchFiscalInline(index, { cst_icms: e.target.value })}
                                                allowEmpty
                                                emptyLabel="—"
                                                className="min-w-[4rem]"
                                            >
                                                {(taxSituationCodes.icms ?? []).map((option) => (
                                                    <option key={option.code} value={option.code}>
                                                        {option.code}
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </td>
                                    <td className="py-2.5 pr-3 align-top text-right">
                                        <TaxChip amount={taxTotal} />
                                    </td>
                                    <td className="py-2.5 align-top">
                                        <div className="flex items-center justify-end gap-1">
                                            <SecondaryButton
                                                type="button"
                                                icon="receipt"
                                                title={readOnly ? 'Ver impostos' : 'Impostos'}
                                                onClick={(event) => {
                                                    event.stopPropagation();
                                                    openDrawer(index);
                                                }}
                                            />
                                            {!readOnly && onRemove && (
                                                <SecondaryButton
                                                    type="button"
                                                    icon="trash"
                                                    aria-label="Remover item"
                                                    onClick={(event) => {
                                                        event.stopPropagation();
                                                        onRemove(index);
                                                    }}
                                                />
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>

            <PurchaseItemFiscalDrawer
                open={drawerIndex != null}
                item={drawerItem}
                itemIndex={drawerIndex}
                product={drawerProduct}
                cfopCodes={cfopCodes}
                taxSituationCodes={taxSituationCodes}
                errors={errors}
                readOnly={readOnly}
                onClose={closeDrawer}
                onApply={handleFiscalApply}
            />
        </>
    );
}
