/** Presets de expressão cron (5 campos: min hora dia mês dia-semana). */
export const CRON_PRESETS = [
    { id: 'weekdays-8', label: 'Segunda a sexta, 8h', expression: '0 8 * * 1-5', hint: 'Dias úteis de manhã' },
    { id: 'daily-8', label: 'Todo dia, 8h', expression: '0 8 * * *', hint: 'Início do expediente' },
    { id: 'daily-18', label: 'Todo dia, 18h', expression: '0 18 * * *', hint: 'Fim do expediente' },
    { id: 'hourly', label: 'A cada hora (minuto 0)', expression: '0 * * * *', hint: 'Roda no começo de cada hora' },
    { id: 'every-15', label: 'A cada 15 minutos', expression: '*/15 * * * *', hint: 'Varredura frequente' },
    { id: 'mon-9', label: 'Segundas, 9h', expression: '0 9 * * 1', hint: 'Reunião semanal' },
];

export const POLL_OPTIONS = [
    { value: 0, label: 'Desligada' },
    { value: 1, label: '1 min' },
    { value: 5, label: '5 min' },
    { value: 10, label: '10 min' },
    { value: 15, label: '15 min' },
    { value: 30, label: '30 min' },
    { value: 60, label: '1 hora' },
];

export const TIME_PRESETS = ['06:00', '08:00', '09:00', '12:00', '14:00', '18:00', '20:00'];

export const WEEKDAYS = [
    { value: 1, label: 'Seg' },
    { value: 2, label: 'Ter' },
    { value: 3, label: 'Qua' },
    { value: 4, label: 'Qui' },
    { value: 5, label: 'Sex' },
    { value: 6, label: 'Sáb' },
    { value: 7, label: 'Dom' },
];

export const EVENT_GROUPS = [
    {
        title: 'Comercial',
        events: [
            { value: 'commercial.sale.created', label: 'Venda criada' },
            { value: 'commercial.sale.updated', label: 'Venda alterada' },
            { value: 'commercial.sale.deleted', label: 'Venda excluída' },
            { value: 'commercial.sale.approved', label: 'Venda aprovada' },
            { value: 'commercial.rental.created', label: 'Locação criada' },
            { value: 'commercial.rental.updated', label: 'Locação alterada' },
            { value: 'commercial.rental.deleted', label: 'Locação excluída' },
            { value: 'commercial.rental.approved', label: 'Locação aprovada' },
        ],
    },
    {
        title: 'Operação e fiscal',
        events: [
            { value: 'ticket.created', label: 'Chamado criado' },
            { value: 'ticket.deleted', label: 'Chamado excluído' },
            { value: 'operation.rental_return.created', label: 'Retorno registrado' },
            { value: 'fiscal.document.rejected', label: 'Nota rejeitada' },
        ],
    },
];

export const HOURLY_MINUTES = [0, 5, 10, 15, 20, 30, 45];

/** Agenda vazia. Horário só aparece quando o fluxo realmente tem esse disparo. */
export function defaultSchedule() {
    return {
        mode: 'simple',
        poll_minutes: null,
        daily_times: [],
        weekly: null,
        hourly_minute: null,
        cron: null,
    };
}

function isClockTime(value) {
    return typeof value === 'string' && /^\d{2}:\d{2}$/.test(value);
}

function normalizeWeekly(weekly) {
    if (!weekly || typeof weekly !== 'object') {
        return null;
    }

    const time = typeof weekly.time === 'string' ? weekly.time.trim() : '';
    if (!isClockTime(time)) {
        return null;
    }

    const days = [...new Set(
        (Array.isArray(weekly.days) ? weekly.days : [])
            .map((day) => Number(day))
            .filter((day) => Number.isInteger(day) && day >= 1 && day <= 7),
    )].sort((left, right) => left - right);

    if (days.length === 0) {
        return null;
    }

    return { days, time };
}

function normalizeHourlyMinute(minute) {
    if (minute === null || minute === undefined || minute === '') {
        return null;
    }

    const value = Number(minute);

    return Number.isInteger(value) && value >= 0 && value <= 59 ? value : null;
}

export function normalizeTriggerConfig(config = {}) {
    const scheduleInput = config.schedule && typeof config.schedule === 'object' ? config.schedule : {};
    const schedule = { ...defaultSchedule(), ...scheduleInput };
    const pollNumber = Number(schedule.poll_minutes ?? config.interval_minutes ?? 0);
    const poll = Number.isFinite(pollNumber) && pollNumber > 0 ? pollNumber : null;

    let dailyTimes = Array.isArray(schedule.daily_times)
        ? [...new Set(schedule.daily_times.filter((time) => isClockTime(time)))]
        : [];

    if (dailyTimes.length === 0 && isClockTime(config.daily_at)) {
        dailyTimes = [config.daily_at];
    }

    dailyTimes.sort();

    const mode = schedule.mode === 'cron' ? 'cron' : 'simple';
    const cronSource = typeof schedule.cron === 'string' && schedule.cron.trim() !== ''
        ? schedule.cron.trim()
        : (typeof config.cron === 'string' ? config.cron.trim() : '');
    const cron = cronSource !== '' ? cronSource : null;
    const rawEvents = Array.isArray(config.events)
        ? config.events.filter((event) => typeof event === 'string' && event !== '')
        : [];

    const normalized = {
        events: rawEvents.slice(0, 1),
        interval_minutes: poll,
        schedule: {
            mode,
            poll_minutes: poll,
            daily_times: dailyTimes,
            weekly: normalizeWeekly(schedule.weekly),
            hourly_minute: normalizeHourlyMinute(schedule.hourly_minute),
            cron: mode === 'cron' ? cron : null,
        },
    };

    if (dailyTimes.length > 0) {
        normalized.daily_at = dailyTimes[0];
    }

    if (mode === 'cron' && cron) {
        normalized.cron = cron;
    }

    return normalized;
}

/** Descrição legível (frontend) para cron comum. */
export function describeCronExpression(expr) {
    const trimmed = (expr ?? '').trim();
    if (!trimmed) {
        return 'Informe uma expressão cron válida.';
    }

    const preset = CRON_PRESETS.find((p) => p.expression === trimmed);
    if (preset) {
        return preset.hint;
    }

    const parts = trimmed.split(/\s+/);
    if (parts.length < 5) {
        return 'Use 5 campos: minuto hora dia mês dia-da-semana (ex.: 0 8 * * 1-5).';
    }

    const [min, hour, , , dow] = parts;
    if (min.startsWith('*/')) {
        return `A cada ${min.slice(2)} minutos`;
    }
    if (hour === '*' && min === '0') {
        return 'No minuto 0 de cada hora';
    }
    if (dow === '1-5' && hour !== '*') {
        return `Dias úteis às ${hour.padStart(2, '0')}:${min.padStart(2, '0')}`;
    }

    return `Expressão personalizada: ${trimmed}`;
}

export function describeScheduleForLabels(triggerConfig) {
    if (!triggerConfig) {
        return '';
    }

    const parts = [];
    const schedule = triggerConfig.schedule ?? {};

    const poll = schedule.poll_minutes ?? triggerConfig.interval_minutes;
    if (poll) {
        parts.push(`Varredura a cada ${poll} min`);
    }

    const dailyTimes = Array.isArray(schedule.daily_times) && schedule.daily_times.length > 0
        ? schedule.daily_times
        : (triggerConfig.daily_at ? [triggerConfig.daily_at] : []);

    if (dailyTimes.length === 1) {
        parts.push(`Todo dia às ${dailyTimes[0]}`);
    } else if (dailyTimes.length > 1) {
        parts.push(`Horários: ${dailyTimes.join(', ')}`);
    }

    if (schedule.weekly?.days?.length && schedule.weekly?.time) {
        parts.push(`Semanal ${schedule.weekly.time}`);
    }

    if (schedule.hourly_minute !== null && schedule.hourly_minute !== undefined && schedule.hourly_minute !== '') {
        parts.push(`A cada hora no minuto ${String(schedule.hourly_minute).padStart(2, '0')}`);
    }

    if (schedule.mode === 'cron' && schedule.cron) {
        parts.push(`Cron: ${schedule.cron}`);
    } else if (triggerConfig.cron) {
        parts.push(`Cron: ${triggerConfig.cron}`);
    }

    return parts.join(' · ');
}
