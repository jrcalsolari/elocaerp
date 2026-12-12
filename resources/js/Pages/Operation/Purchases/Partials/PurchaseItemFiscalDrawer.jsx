import CurrencyInput from '@/Components/Form/CurrencyInput';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { taxCodeLabel } from '@/config/fiscalTaxLabels';
import { getFieldError } from '@/utils/formErrors';
import { formatMoney } from '@/utils/money';
import {
    calcTaxAmount,
    codedOptionLabel,
    defaultPurchaseFiscalItem,
    findTax,
    lineTaxTotalFromFormItem,
    patchTax,
    PURCHASE_TAX_CODES,
} from '@/utils/purchaseFiscal';
import { useEffect, useState } from 'react';

function TaxSituationSelect({ label, value, onChange, options = [], error, disabled }) {
    return (
        <FormField label={label} error={error}>
            <Select
                value={value ?? ''}
                onChange={(e) => onChange(e.target.value)}
                allowEmpty
                emptyLabel="Selecione"
                hasError={Boolean(error)}
                disabled={disabled}
            >
                {options.map((option) => (
                    <option key={option.code} value={option.code}>
                        {codedOptionLabel(option.code, option.description)}
                    </option>
                ))}
            </Select>
        </FormField>
    );
}

function TaxRow({ tax, onChange, readOnly }) {
    const update = (field, rawValue) => {
        const next = { ...tax, [field]: rawValue };

        if ((field === 'base_amount' || field === 'rate') && !readOnly) {
            const autoAmount = calcTaxAmount(next.base_amount, next.rate);
            if (autoAmount !== '') {
                next.amount = autoAmount;
            }
        }

        onChange(next);
    };

    return (
        <tr className="border-b border-gray-100 last:border-0 dark:border-gray-800">
            <td className="py-2.5 pl-3 pr-2 text-sm font-medium text-gray-700 dark:text-gray-200">
                {taxCodeLabel(tax.tax_code)}
            </td>
            <td className="py-2 pr-2">
                <CurrencyInput
                    className="block w-full text-sm"
                    value={tax.base_amount ?? ''}
                    onChange={(e) => update('base_amount', e.target.value)}
                    readOnly={readOnly}
                    aria-label={`Base ${tax.tax_code}`}
                />
            </td>
            <td className="py-2 pr-2">
                <TextInput
                    type="number"
                    step="0.01"
                    className="block w-full text-sm"
                    value={tax.rate ?? ''}
                    onChange={(e) => update('rate', e.target.value)}
                    readOnly={readOnly}
                    aria-label={`Alíquota ${tax.tax_code}`}
                />
            </td>
            <td className="py-2 pr-3">
                <CurrencyInput
                    className="block w-full text-sm"
                    value={tax.amount ?? ''}
                    onChange={(e) => update('amount', e.target.value)}
                    readOnly={readOnly}
                    aria-label={`Valor ${tax.tax_code}`}
                />
            </td>
        </tr>
    );
}

export default function PurchaseItemFiscalDrawer({
    open,
    item,
    itemIndex,
    product = null,
    cfopCodes = [],
    taxSituationCodes = {},
    errors = {},
    readOnly = false,
    onClose,
    onApply,
}) {
    const [draft, setDraft] = useState(item?.fiscal ?? defaultPurchaseFiscalItem(product));

    useEffect(() => {
        if (open) {
            setDraft(item?.fiscal ?? defaultPurchaseFiscalItem(product));
        }
    }, [open, item, product]);

    if (!open || itemIndex == null) {
        return null;
    }

    const productName = product?.name ?? item?.description ?? 'Produto';
    const prefix = `items.${itemIndex}.fiscal`;
    const lineTotal = lineTaxTotalFromFormItem({ fiscal: draft });

    const patchFiscal = (patch) => setDraft((current) => ({ ...current, ...patch }));

    const patchItemTax = (taxCode, patch) => {
        setDraft((current) => patchTax(current, taxCode, patch));
    };

    const handleApply = () => {
        onApply?.(itemIndex, draft);
        onClose?.();
    };

    return (
        <div className="fixed inset-0 z-[60]" role="dialog" aria-modal="true" aria-label={`Impostos — ${productName}`}>
            <button
                type="button"
                className="absolute inset-0 bg-black/40"
                aria-label="Fechar painel"
                onClick={onClose}
            />
            <div className="absolute inset-y-0 right-0 flex w-full max-w-lg flex-col border-l border-gray-200 bg-white shadow-xl dark:border-gray-700 dark:bg-gray-900">
                <div className="flex items-start justify-between gap-3 border-b border-gray-100 px-4 py-4 dark:border-gray-800">
                    <div className="min-w-0">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Impostos do item</p>
                        <h3 className="mt-0.5 truncate text-base font-semibold text-gray-900 dark:text-gray-100">
                            {productName}
                        </h3>
                    </div>
                    <SecondaryButton type="button" icon="xmark" onClick={onClose} aria-label="Fechar" />
                </div>

                <div className="flex-1 overflow-y-auto px-4 py-4">
                    <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Identificação</p>
                    <FormGrid className="mb-6">
                        <FormField label="CFOP" span={6} error={getFieldError(errors, `${prefix}.cfop`)}>
                            <Select
                                value={draft.cfop ?? ''}
                                onChange={(e) => patchFiscal({ cfop: e.target.value })}
                                allowEmpty
                                hasError={Boolean(getFieldError(errors, `${prefix}.cfop`))}
                                disabled={readOnly}
                            >
                                {cfopCodes.map((entry) => (
                                    <option key={entry.code} value={entry.code}>
                                        {codedOptionLabel(entry.code, entry.description)}
                                    </option>
                                ))}
                            </Select>
                        </FormField>
                        <FormField label="NCM" span={6} error={getFieldError(errors, `${prefix}.ncm`)}>
                            <TextInput
                                className="block w-full"
                                value={draft.ncm ?? ''}
                                onChange={(e) => patchFiscal({ ncm: e.target.value })}
                                readOnly={readOnly}
                            />
                        </FormField>
                        <div className="sm:col-span-6">
                            <TaxSituationSelect
                                label="CST ICMS"
                                value={draft.cst_icms}
                                onChange={(value) => patchFiscal({ cst_icms: value })}
                                options={taxSituationCodes.icms ?? []}
                                error={getFieldError(errors, `${prefix}.cst_icms`)}
                                disabled={readOnly}
                            />
                        </div>
                        <div className="sm:col-span-6">
                            <TaxSituationSelect
                                label="Origem"
                                value={draft.orig}
                                onChange={(value) => patchFiscal({ orig: value })}
                                options={taxSituationCodes.origin ?? []}
                                error={getFieldError(errors, `${prefix}.orig`)}
                                disabled={readOnly}
                            />
                        </div>
                    </FormGrid>

                    <p className="mb-3 text-xs font-semibold uppercase tracking-wide text-gray-500">Tributos</p>
                    <div className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                        <table className="min-w-full">
                            <thead>
                                <tr className="border-b border-gray-200 bg-gray-50 text-left text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:bg-gray-950/40">
                                    <th className="py-2 pl-3 pr-2">Tributo</th>
                                    <th className="py-2 pr-2">Base</th>
                                    <th className="py-2 pr-2">Alíq. %</th>
                                    <th className="py-2 pr-3">Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                {PURCHASE_TAX_CODES.map((code) => (
                                    <TaxRow
                                        key={code}
                                        tax={findTax(draft, code)}
                                        onChange={(tax) => patchItemTax(code, tax)}
                                        readOnly={readOnly}
                                    />
                                ))}
                            </tbody>
                        </table>
                    </div>

                    <p className="mt-4 text-sm text-gray-600 dark:text-gray-300">
                        Total impostos da linha:{' '}
                        <span className="font-semibold tabular-nums text-gray-900 dark:text-gray-100">
                            {formatMoney(lineTotal)}
                        </span>
                    </p>
                </div>

                {!readOnly ? (
                    <div className="flex justify-end gap-2 border-t border-gray-100 px-4 py-4 dark:border-gray-800">
                        <SecondaryButton type="button" onClick={onClose}>
                            Cancelar
                        </SecondaryButton>
                        <PrimaryButton type="button" onClick={handleApply}>
                            Aplicar
                        </PrimaryButton>
                    </div>
                ) : (
                    <div className="flex justify-end border-t border-gray-100 px-4 py-4 dark:border-gray-800">
                        <SecondaryButton type="button" onClick={onClose}>
                            Fechar
                        </SecondaryButton>
                    </div>
                )}
            </div>
        </div>
    );
}

export function PurchaseFiscalHeaderFields({ data, setData, errors = {}, readOnly = false }) {
    return (
        <FormGrid>
            <FormField label="Nº NF-e (opcional)" span={3} error={getFieldError(errors, 'nfe_number')}>
                <TextInput
                    className="block w-full"
                    value={data.nfe_number ?? ''}
                    onChange={(e) => setData('nfe_number', e.target.value)}
                    readOnly={readOnly}
                />
            </FormField>
            <FormField label="Série" span={2} error={getFieldError(errors, 'nfe_series')}>
                <TextInput
                    className="block w-full"
                    value={data.nfe_series ?? ''}
                    onChange={(e) => setData('nfe_series', e.target.value)}
                    readOnly={readOnly}
                />
            </FormField>
            <FormField label="Chave de acesso (44 dígitos)" span={7} error={getFieldError(errors, 'nfe_access_key')}>
                <TextInput
                    className="block w-full font-mono text-xs"
                    value={data.nfe_access_key ?? ''}
                    onChange={(e) => setData('nfe_access_key', e.target.value.replace(/\D/g, '').slice(0, 44))}
                    readOnly={readOnly}
                />
            </FormField>
        </FormGrid>
    );
}
