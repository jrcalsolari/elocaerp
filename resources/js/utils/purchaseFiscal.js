import { parseCurrencyInput } from '@/utils/formErrors';

/** Impostos editáveis por linha de compra manual */
export const PURCHASE_TAX_CODES = ['ICMS', 'ST', 'IPI', 'PIS', 'COFINS'];

export function parseMoneyValue(value) {
    if (value === '' || value === null || value === undefined) {
        return 0;
    }

    if (typeof value === 'number') {
        return Number.isFinite(value) ? value : 0;
    }

    const parsed = parseCurrencyInput(String(value));

    if (parsed === '') {
        return 0;
    }

    return Number(parsed) || 0;
}

export function emptyPurchaseTax(taxCode) {
    return {
        tax_code: taxCode,
        base_amount: '',
        rate: '',
        amount: '',
        groups: {},
    };
}

export function defaultPurchaseFiscalItem(product = null) {
    return {
        cfop: '1102',
        ncm: product?.ncm?.code ?? product?.ncm_code ?? '',
        cst_icms: '',
        orig: product?.origin ?? '0',
        taxes: PURCHASE_TAX_CODES.map((code) => emptyPurchaseTax(code)),
    };
}

export function findTax(fiscalItem, taxCode) {
    return (fiscalItem?.taxes ?? []).find((tax) => tax.tax_code === taxCode)
        ?? emptyPurchaseTax(taxCode);
}

export function patchTax(fiscalItem, taxCode, patch) {
    const taxes = [...(fiscalItem?.taxes ?? PURCHASE_TAX_CODES.map(emptyPurchaseTax))];
    const index = taxes.findIndex((tax) => tax.tax_code === taxCode);

    if (index === -1) {
        taxes.push({ ...emptyPurchaseTax(taxCode), ...patch });
    } else {
        taxes[index] = { ...taxes[index], ...patch };
    }

    return { ...fiscalItem, taxes };
}

export function calcTaxAmount(base, rate) {
    const b = Number(base);
    const r = Number(rate);

    if (!Number.isFinite(b) || !Number.isFinite(r) || b <= 0 || r <= 0) {
        return '';
    }

    return roundMoney(b * r / 100);
}

export function roundMoney(value) {
    return Math.round(Number(value) * 100) / 100;
}

export function lineSubtotal(item) {
    return roundMoney(Number(item.quantity || 0) * Number(item.unit_price || 0));
}

export function lineTaxTotalFromFormItem(item) {
    return roundMoney(
        (item?.fiscal?.taxes ?? []).reduce(
            (acc, tax) => acc + parseMoneyValue(tax.amount),
            0,
        ),
    );
}

export function sumTaxAmounts(items = []) {
    return roundMoney(
        items.reduce((sum, item) => {
            const itemTaxes = (item.fiscal?.taxes ?? []).reduce(
                (acc, tax) => acc + parseMoneyValue(tax.amount),
                0,
            );

            return sum + itemTaxes;
        }, 0),
    );
}

/** Agrega ICMSTot a partir das linhas informadas manualmente */
export function computeIcmsTotFromItems(items = [], { freight = 0, discount = 0 } = {}) {
    const tot = {
        vProd: 0,
        vBC: 0,
        vICMS: 0,
        vBCST: 0,
        vST: 0,
        vIPI: 0,
        vPIS: 0,
        vCOFINS: 0,
        vFrete: roundMoney(freight),
        vDesc: roundMoney(discount),
        vOutro: 0,
    };

    items.forEach((item) => {
        if (item.is_service) {
            return;
        }

        tot.vProd += lineSubtotal(item);

        (item.fiscal?.taxes ?? []).forEach((tax) => {
            const base = parseMoneyValue(tax.base_amount);
            const amount = parseMoneyValue(tax.amount);

            switch (tax.tax_code) {
                case 'ICMS':
                    tot.vBC += base;
                    tot.vICMS += amount;
                    break;
                case 'ST':
                    tot.vBCST += base;
                    tot.vST += amount;
                    break;
                case 'IPI':
                    tot.vIPI += amount;
                    break;
                case 'PIS':
                    tot.vPIS += amount;
                    break;
                case 'COFINS':
                    tot.vCOFINS += amount;
                    break;
                default:
                    break;
            }
        });
    });

    Object.keys(tot).forEach((key) => {
        tot[key] = roundMoney(tot[key]);
    });

    tot.vNF = roundMoney(tot.vProd + tot.vST + tot.vIPI + tot.vFrete - tot.vDesc);

    return tot;
}

export function mapFiscalItemFromDocument(fiscalItem) {
    if (!fiscalItem) {
        return defaultPurchaseFiscalItem();
    }

    const taxesByCode = Object.fromEntries(
        (fiscalItem.taxes ?? []).map((tax) => [tax.tax_code, tax]),
    );

    return {
        cfop: fiscalItem.cfop ?? '',
        ncm: fiscalItem.ncm ?? '',
        cst_icms: fiscalItem.cst_icms ?? '',
        orig: taxesByCode.ICMS?.groups?.orig ?? '0',
        taxes: PURCHASE_TAX_CODES.map((code) => {
            const tax = taxesByCode[code];

            if (!tax) {
                return emptyPurchaseTax(code);
            }

            return {
                tax_code: code,
                base_amount: tax.base_amount ?? '',
                rate: tax.rate ?? '',
                amount: tax.amount ?? '',
                groups: tax.groups ?? {},
            };
        }),
    };
}

export function mergeFiscalOnProductChange(currentFiscal, product = null) {
    const defaults = defaultPurchaseFiscalItem(product);

    if (!currentFiscal) {
        return defaults;
    }

    const hasData = Boolean(currentFiscal.cfop)
        || Boolean(currentFiscal.cst_icms)
        || (currentFiscal.taxes ?? []).some(
            (tax) => parseMoneyValue(tax.amount) > 0 || parseMoneyValue(tax.base_amount) > 0,
        );

    if (!hasData) {
        return defaults;
    }

    return {
        ...currentFiscal,
        ncm: currentFiscal.ncm || defaults.ncm,
        orig: currentFiscal.orig || defaults.orig,
    };
}

export function codedOptionLabel(code, description) {
    if (!code) {
        return description ?? '';
    }

    return description ? `${code} — ${description}` : String(code);
}
