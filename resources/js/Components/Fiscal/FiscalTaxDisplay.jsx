import { useState } from 'react';
import {
    buildIcmsTotEntries,
    formatTaxGroups,
    formatTaxRate,
    isTaxRowEmpty,
    sortTaxes,
    taxCodeLabel,
} from '@/config/fiscalTaxLabels';
import { formatMoney } from '@/utils/money';

function TaxDetailBadges({ groups = {} }) {
    const details = formatTaxGroups(groups);

    if (details.length === 0) {
        return <span className="text-gray-400">—</span>;
    }

    return (
        <div className="flex flex-wrap gap-1">
            {details.map((detail) => (
                <span
                    key={detail.key}
                    className="inline-flex rounded-md bg-gray-100 px-2 py-0.5 text-[11px] text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                >
                    {detail.label}: {detail.value}
                </span>
            ))}
        </div>
    );
}

function TotalsTable({ taxSummary = {}, showZeroValues = false }) {
    const [showZeros, setShowZeros] = useState(false);
    const groups = buildIcmsTotEntries(taxSummary, { showZeroValues: showZeroValues || showZeros });
    const visibleGroups = groups.filter((group) => group.rows.length > 0);

    if (visibleGroups.length === 0) {
        return null;
    }

    const hasHiddenZeros = !showZeroValues
        && buildIcmsTotEntries(taxSummary, { showZeroValues: true })
            .some((group) => group.rows.some((row) => Number(row.value) === 0));

    return (
        <div className="space-y-4">
            {visibleGroups.map((group) => (
                <div key={group.title}>
                    <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        {group.title}
                    </p>
                    <div className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700">
                        <table className="min-w-full text-sm">
                            <tbody>
                                {group.rows.map((row) => (
                                    <tr
                                        key={row.key}
                                        className={`border-b border-gray-100 last:border-0 dark:border-gray-800 ${
                                            row.highlight ? 'bg-gray-50/80 dark:bg-gray-950/40' : ''
                                        }`}
                                    >
                                        <td className="py-2.5 pl-3 pr-4 text-gray-600 dark:text-gray-300">
                                            {row.label}
                                        </td>
                                        <td className={`py-2.5 pr-3 text-right tabular-nums ${
                                            row.highlight
                                                ? 'text-base font-semibold text-gray-900 dark:text-gray-100'
                                                : 'text-gray-900 dark:text-gray-100'
                                        }`}
                                        >
                                            {formatMoney(row.value)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            ))}

            {hasHiddenZeros && (
                <button
                    type="button"
                    className="text-xs font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                    onClick={() => setShowZeros((open) => !open)}
                >
                    {showZeros ? 'Ocultar totais zerados' : 'Ver totais zerados do XML'}
                </button>
            )}
        </div>
    );
}

function ItemTaxesSection({ items = [], showZeroValues = false, compact = false }) {
    const [expandedItems, setExpandedItems] = useState({});

    if (items.length === 0) {
        return (
            <p className="text-sm text-gray-500 dark:text-gray-400">Nenhum item com impostos.</p>
        );
    }

    const toggleItem = (key) => {
        setExpandedItems((current) => ({ ...current, [key]: !current[key] }));
    };

    return (
        <div className="space-y-3">
            {items.map((item, index) => {
                const itemKey = item.id ?? `item-${index}`;
                const allTaxes = sortTaxes(item.taxes ?? []);
                const visibleTaxes = showZeroValues
                    ? allTaxes
                    : allTaxes.filter((tax) => !isTaxRowEmpty(tax));
                const hiddenCount = allTaxes.length - visibleTaxes.length;
                const showAll = expandedItems[itemKey] ?? false;
                const taxes = showAll ? allTaxes : visibleTaxes;

                return (
                    <div
                        key={itemKey}
                        className="overflow-hidden rounded-lg border border-gray-200 dark:border-gray-700"
                    >
                        <div className={`border-b border-gray-100 bg-gray-50/70 px-3 dark:border-gray-800 dark:bg-gray-950/30 ${compact ? 'py-2' : 'py-2.5'}`}>
                            <p className="text-sm font-medium text-gray-900 dark:text-gray-100">
                                {item.description ?? 'Item'}
                            </p>
                            <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                {[
                                    item.ncm && `NCM ${item.ncm}`,
                                    item.cfop && `CFOP ${item.cfop}`,
                                    item.cst_icms && `CST ${item.cst_icms}`,
                                ].filter(Boolean).join(' · ')}
                            </p>
                        </div>

                        {taxes.length === 0 ? (
                            <p className="px-3 py-3 text-xs text-gray-500">Sem impostos relevantes.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full text-sm">
                                    <thead>
                                        <tr className="border-b border-gray-200 bg-white text-left text-[11px] uppercase tracking-wide text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                                            <th className="py-2 pl-3 pr-2 font-medium">Imposto</th>
                                            <th className="py-2 pr-3 text-right font-medium">Base</th>
                                            <th className="py-2 pr-3 text-right font-medium">Alíq.</th>
                                            <th className="py-2 pr-3 text-right font-medium">Valor</th>
                                            {!compact && <th className="py-2 pr-3 font-medium">Detalhes</th>}
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {taxes.map((tax) => (
                                            <tr
                                                key={tax.id ?? `${itemKey}-${tax.tax_code}`}
                                                className="border-b border-gray-100 last:border-0 dark:border-gray-800"
                                            >
                                                <td className="py-2 pl-3 pr-2 font-medium text-gray-800 dark:text-gray-100">
                                                    {taxCodeLabel(tax.tax_code)}
                                                </td>
                                                <td className="py-2 pr-3 text-right tabular-nums text-gray-700 dark:text-gray-300">
                                                    {formatMoney(tax.base_amount)}
                                                </td>
                                                <td className="py-2 pr-3 text-right tabular-nums text-gray-700 dark:text-gray-300">
                                                    {formatTaxRate(tax.rate)}
                                                </td>
                                                <td className="py-2 pr-3 text-right tabular-nums font-medium text-gray-900 dark:text-gray-100">
                                                    {formatMoney(tax.amount)}
                                                </td>
                                                {!compact && (
                                                    <td className="py-2 pr-3 min-w-[12rem]">
                                                        <TaxDetailBadges groups={tax.groups} />
                                                    </td>
                                                )}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}

                        {!showZeroValues && hiddenCount > 0 && (
                            <div className="border-t border-gray-100 px-3 py-2 dark:border-gray-800">
                                <button
                                    type="button"
                                    className="text-xs font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                                    onClick={() => toggleItem(itemKey)}
                                >
                                    {showAll
                                        ? 'Ocultar impostos zerados'
                                        : `Ver mais ${hiddenCount} imposto(s) zerado(s)`}
                                </button>
                            </div>
                        )}
                    </div>
                );
            })}
        </div>
    );
}

export default function FiscalTaxDisplay({
    taxSummary = {},
    items = [],
    showTotals = true,
    showItemTaxes = true,
    showZeroValues = false,
    compact = false,
    embedded = false,
}) {
    const totalGroups = buildIcmsTotEntries(taxSummary, { showZeroValues });
    const hasTotals = showTotals && totalGroups.some((group) => group.rows.length > 0);
    const hasItems = showItemTaxes && items.length > 0;

    if (!hasTotals && !hasItems) {
        return null;
    }

    const wrapperClass = embedded
        ? 'space-y-5'
        : compact
            ? 'space-y-4'
            : 'space-y-5 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900';

    return (
        <div className={wrapperClass}>
            {hasTotals && (
                <div>
                    {!compact && (
                        <h3 className="mb-3 text-sm font-semibold text-gray-900 dark:text-gray-100">
                            Totais da NF-e
                        </h3>
                    )}
                    <TotalsTable taxSummary={taxSummary} showZeroValues={showZeroValues} />
                </div>
            )}

            {hasItems && (
                <div>
                    {!compact && (
                        <h3 className={`font-semibold text-gray-900 dark:text-gray-100 ${embedded ? 'mb-2 text-xs uppercase tracking-wide text-gray-500' : 'mb-3 text-sm'}`}>
                            Impostos por item
                        </h3>
                    )}
                    <ItemTaxesSection
                        items={items}
                        showZeroValues={showZeroValues}
                        compact={compact}
                    />
                </div>
            )}
        </div>
    );
}

/** Linhas compactas para o resumo lateral do formulário */
export function FiscalTaxSidebarLines({ taxSummary = {} }) {
    const lines = buildIcmsTotEntries(taxSummary, { showZeroValues: false })
        .flatMap((group) => group.rows)
        .filter((row) => row.key !== 'vNF');

    if (lines.length === 0) {
        return null;
    }

    return (
        <div className="space-y-1.5 border-t border-gray-100 pt-2 dark:border-gray-800">
            <p className="text-[11px] font-semibold uppercase tracking-wide text-gray-400">Impostos (XML)</p>
            {lines.map((line) => (
                <div key={line.key} className="flex justify-between gap-3 text-xs">
                    <span className="text-gray-500 dark:text-gray-400">{line.label}</span>
                    <span className="shrink-0 tabular-nums text-gray-700 dark:text-gray-200">
                        {formatMoney(line.value)}
                    </span>
                </div>
            ))}
        </div>
    );
}
