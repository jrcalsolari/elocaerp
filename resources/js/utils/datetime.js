/**
 * Interpreta YYYY-MM-DD (ou ISO com hora) como data de calendário local, sem deslocar fuso.
 */
export function parseCalendarDate(value) {
    if (!value) {
        return null;
    }

    const datePart = String(value).slice(0, 10);
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(datePart);

    if (match) {
        return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    }

    const parsed = new Date(value);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

/**
 * YYYY-MM-DD no calendário local. Não usa toISOString(), que vira o dia após 21h em UTC-3.
 */
export function toCalendarDateInput(value = new Date()) {
    const date = value instanceof Date ? new Date(value.getTime()) : parseCalendarDate(value);

    if (!date || Number.isNaN(date.getTime())) {
        return '';
    }

    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${year}-${month}-${day}`;
}

export function addCalendarDays(value, days) {
    const date = startOfCalendarDay(value instanceof Date ? value : (parseCalendarDate(value) ?? new Date()));

    if (!date) {
        return '';
    }

    date.setDate(date.getDate() + Number(days));

    return toCalendarDateInput(date);
}

export function startOfCalendarDay(value = new Date()) {
    const date = value instanceof Date ? new Date(value) : parseCalendarDate(value);

    if (!date) {
        return null;
    }

    date.setHours(0, 0, 0, 0);

    return date;
}

export function isCalendarDateBefore(value, reference = new Date()) {
    const date = startOfCalendarDay(parseCalendarDate(value));
    const ref = startOfCalendarDay(reference);

    if (!date || !ref) {
        return false;
    }

    return date < ref;
}

/**
 * Instante anterior ao início do dia local. Data sem hora usa o calendário.
 */
export function isBeforeToday(value, reference = new Date()) {
    if (!value) {
        return false;
    }

    const raw = String(value);

    if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) {
        return isCalendarDateBefore(raw, reference);
    }

    const parsed = new Date(raw.includes(' ') ? raw.replace(' ', 'T') : raw);

    if (Number.isNaN(parsed.getTime())) {
        return false;
    }

    const start = startOfCalendarDay(reference);

    return start ? parsed < start : false;
}

export function isCalendarDateToday(value, reference = new Date()) {
    const date = startOfCalendarDay(parseCalendarDate(value));
    const ref = startOfCalendarDay(reference);

    if (!date || !ref) {
        return false;
    }

    return date.getTime() === ref.getTime();
}

/**
 * Data e hora no padrão pt-BR (timestamps de auditoria: created_at, updated_at, etc.).
 */
export function formatDateTime(value) {
    if (!value) {
        return '—';
    }

    const raw = String(value);
    const isDateOnly = /^\d{4}-\d{2}-\d{2}$/.test(raw);

    if (isDateOnly) {
        return formatDate(raw);
    }

    const parsed = new Date(value);

    return Number.isNaN(parsed.getTime()) ? '—' : parsed.toLocaleString('pt-BR');
}

/**
 * Apenas data no padrão pt-BR (campos de negócio: vencimento, emissão, etc.).
 */
export function formatDate(value) {
    const date = parseCalendarDate(value);

    return date ? date.toLocaleDateString('pt-BR') : '—';
}

/**
 * Data/hora compacta para mensagens de chat (sutil, contexto relativo quando recente).
 */
export function formatMessageTimestamp(value) {
    if (! value) {
        return 'Agora';
    }

    const date = new Date(value);
    const now = new Date();
    const time = date.toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

    if (date.toDateString() === now.toDateString()) {
        return time;
    }

    const yesterday = new Date(now);
    yesterday.setDate(yesterday.getDate() - 1);

    if (date.toDateString() === yesterday.toDateString()) {
        return `Ontem · ${time}`;
    }

    if (date.getFullYear() === now.getFullYear()) {
        const dayMonth = date.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' });

        return `${dayMonth} · ${time}`;
    }

    const dayMonthYear = date.toLocaleDateString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });

    return `${dayMonthYear} · ${time}`;
}
