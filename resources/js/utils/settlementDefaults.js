import { relation } from '@/utils/model';

function uniqueIds(values) {
    return [...new Set(values.filter(Boolean).map(String))];
}

export function titlePaymentMethodId(title) {
    if (!title) {
        return null;
    }

    return title.settlement_payment_method_id
        || title.payment_method_id
        || relation(title, 'paymentMethod')?.id
        || relation(title, 'currentSlip')?.payment_method_id
        || null;
}

export function titleFinancialAccountId(title) {
    if (!title) {
        return null;
    }

    if (title.settlement_financial_account_id) {
        return title.settlement_financial_account_id;
    }

    const slip = relation(title, 'currentSlip');

    if (slip?.financial_account_id) {
        return slip.financial_account_id;
    }

    return relation(title, 'paymentMethod')?.financial_account_id || null;
}

export function titleBoletoFinancialAccountId(title) {
    if (!title) {
        return null;
    }

    return title.boleto_financial_account_id
        || relation(title, 'currentSlip')?.financial_account_id
        || null;
}

export function resolveSettlementDefaults({
    title = null,
    bulkTitles = null,
    paymentMethods = [],
} = {}) {
    const titles = Array.isArray(bulkTitles) && bulkTitles.length > 0
        ? bulkTitles
        : (title ? [title] : []);

    const methodIds = uniqueIds(titles.map(titlePaymentMethodId));
    const accountIds = uniqueIds(titles.map(titleFinancialAccountId));

    const paymentMethodId = methodIds.length === 1 ? methodIds[0] : null;
    let financialAccountId = accountIds.length === 1 ? accountIds[0] : null;

    if (!financialAccountId && paymentMethodId) {
        const method = paymentMethods.find((row) => String(row.id) === String(paymentMethodId));
        financialAccountId = method?.financial_account_id || null;
    }

    return { paymentMethodId, financialAccountId };
}

export function mergePaymentMethodOptions(paymentMethods = [], titles = []) {
    const list = [...paymentMethods];
    const ids = new Set(list.map((row) => String(row.id)));

    titles.forEach((title) => {
        const method = relation(title, 'paymentMethod');

        if (method?.id && !ids.has(String(method.id))) {
            list.push(method);
            ids.add(String(method.id));
        }
    });

    return list;
}

export function mergeAccountOptions(financialAccounts = [], titles = []) {
    const list = [...financialAccounts];
    const ids = new Set(list.map((row) => String(row.id)));

    titles.forEach((title) => {
        const slipAccount = relation(relation(title, 'currentSlip'), 'financialAccount');
        const methodAccount = relation(relation(title, 'paymentMethod'), 'financialAccount');
        const account = slipAccount || methodAccount;

        if (account?.id && !ids.has(String(account.id))) {
            list.push(account);
            ids.add(String(account.id));
        }
    });

    return list;
}

export function accountDiffersFromBoleto(accountId, titles = []) {
    if (!accountId) {
        return false;
    }

    return titles.some((title) => {
        const boletoId = titleBoletoFinancialAccountId(title);

        return Boolean(boletoId) && String(boletoId) !== String(accountId);
    });
}

export function canQuickSettle(title) {
    if (!title) {
        return false;
    }

    if (!['open', 'partial'].includes(title.status)) {
        return false;
    }

    const remaining = Math.max(0, Number(title.amount ?? 0) - Number(title.paid_amount ?? 0));

    if (remaining <= 0) {
        return false;
    }

    return Boolean(titlePaymentMethodId(title) && titleFinancialAccountId(title));
}
