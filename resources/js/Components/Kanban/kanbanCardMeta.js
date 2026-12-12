import { formatDate, formatDateTime, isCalendarDateBefore } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';

export function documentPartyName(row, roles = ['customer', 'client']) {
    const party = row?.parties?.find((item) => roles.includes(item.role))
        ?? row?.customer
        ?? row?.document?.parties?.find((item) => roles.includes(item.role))
        ?? row?.document?.customer;

    return party?.partner?.name ?? row?.partner?.name ?? row?.document?.customer?.partner?.name ?? null;
}

export function movementCardTitle(row, fallback = 'Envio') {
    return row?.document?.number || row?.number || fallback;
}

export function statusKey(status) {
    if (status == null || status === '') {
        return null;
    }

    if (typeof status === 'object') {
        const key = status.value ?? status.key ?? null;

        return key == null || key === '' ? null : String(key);
    }

    return String(status);
}

export function statusDisplay(status, labels = {}) {
    const key = statusKey(status);

    if (!key) {
        return null;
    }

    return labels?.[key] ?? key;
}

export function recordTitle(row, statusLabels = {}, { includeStatus = true } = {}) {
    const number = row?.number || row?.document?.number;
    const status = includeStatus ? statusDisplay(row?.status, statusLabels) : null;

    if (number) {
        return status ? `${number} · ${status}` : number;
    }

    if (row?.type === 'shipment') {
        return 'Envio';
    }

    if (row?.type === 'return') {
        return 'Retorno';
    }

    return row?.description || row?.subject || '—';
}

export function slaStateFromDetails(details) {
    if (details?.resolved_at || details?.closed_at) {
        return null;
    }

    const due = details?.resolution_due_at || details?.first_response_due_at;

    if (!due) {
        return null;
    }

    const dueDate = new Date(due);
    const now = Date.now();

    if (Number.isNaN(dueDate.getTime())) {
        return null;
    }

    if (dueDate.getTime() < now) {
        return 'breached';
    }

    const created = details?.created_at ? new Date(details.created_at).getTime() : dueDate.getTime() - 36e5 * 24;
    const total = dueDate.getTime() - created;
    const remaining = dueDate.getTime() - now;

    if (total > 0 && remaining / total <= 0.2) {
        return 'at_risk';
    }

    return null;
}

export function isOverdueDate(value) {
    return isCalendarDateBefore(value);
}

export function defaultCardMeta(row, amountKey, statusLabels = {}, { includeStatus = false } = {}) {
    const isTicket = row?.type === 'ticket';
    const partner = documentPartyName(row);
    const hideAmount = isTicket || amountKey === false;
    const amount = hideAmount
        ? null
        : (amountKey ? row?.[amountKey] : row?.total ?? row?.amount);
    const calendarDate = isTicket ? null : (row?.due_date || row?.issue_date);
    const timestamp = row?.due_at || row?.created_at;

    return {
        title: recordTitle(row, statusLabels, { includeStatus }),
        subtitle: partner,
        amount: amount != null && amount !== '' ? formatMoney(amount) : null,
        when: calendarDate ? formatDate(calendarDate) : (timestamp ? formatDateTime(timestamp) : null),
        overdue: isTicket ? false : isOverdueDate(row?.due_date || row?.due_at),
    };
}
