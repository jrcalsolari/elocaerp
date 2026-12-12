import TriggerEventSelect from '@/Components/Automation/TriggerEventSelect';
import FormSection from '@/Components/FormSection';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import { useTriggerCatalog } from '@/Components/Automation/TriggerCatalogContext';
import {
    CRON_PRESETS,
    HOURLY_MINUTES,
    POLL_OPTIONS,
    TIME_PRESETS,
    WEEKDAYS,
    describeCronExpression,
    defaultSchedule,
    normalizeTriggerConfig,
} from '@/config/automationSchedule';
import { useMemo, useState } from 'react';

const TABS = [
    { id: 'events', label: 'Eventos', icon: '⚡' },
    { id: 'timing', label: 'Horários', icon: '🕐' },
    { id: 'cron', label: 'Cron avançado', icon: '⌗' },
];

function mergeSchedule(config, patch) {
    return {
        ...config,
        schedule: { ...defaultSchedule(), ...(config.schedule ?? {}), ...patch },
    };
}

/**
 * @param {('events'|'timing'|'cron')[] | null} visibleTabs — restringe abas (wizard de criação de fluxo).
 */
export default function AutomationSchedulePicker({
    value,
    onChange,
    errors = {},
    variant = 'card',
    showHeading = true,
    visibleTabs = null,
    eventSelection = 'single',
}) {
    const { eventGroups } = useTriggerCatalog();
    const config = useMemo(() => normalizeTriggerConfig(value ?? {}), [value]);
    const schedule = config.schedule ?? defaultSchedule();
    const tabs = useMemo(() => {
        if (!visibleTabs?.length) {
            return TABS;
        }

        return TABS.filter((tab) => visibleTabs.includes(tab.id));
    }, [visibleTabs]);
    const defaultTab = tabs[0]?.id ?? 'events';
    const [activeTab, setActiveTab] = useState(() => {
        if (tabs.length === 1) {
            return tabs[0].id;
        }

        if (tabs.some((t) => t.id === 'timing')) {
            return schedule.mode === 'cron' && tabs.some((t) => t.id === 'cron') ? 'cron' : 'timing';
        }

        return defaultTab;
    });
    const [eventQuery, setEventQuery] = useState('');

    const setConfig = (next) => {
        onChange(normalizeTriggerConfig(next));
    };

    const toggleEvent = (eventKey, checked) => {
        const events = new Set(config.events ?? []);
        if (checked) {
            events.add(eventKey);
        } else {
            events.delete(eventKey);
        }
        setConfig({ ...config, events: [...events] });
    };

    const setPoll = (minutes) => {
        const poll = minutes > 0 ? minutes : null;
        const mode = schedule.mode === 'cron' ? 'cron' : 'simple';
        setConfig({
            ...config,
            interval_minutes: poll,
            schedule: { ...schedule, poll_minutes: poll, mode },
        });
    };

    const addDailyTime = (time) => {
        if (!time) {
            return;
        }
        const times = new Set(schedule.daily_times ?? []);
        times.add(time);
        setConfig(
            mergeSchedule(config, {
                mode: 'simple',
                daily_times: [...times].sort(),
            }),
        );
    };

    const removeDailyTime = (time) => {
        setConfig(
            mergeSchedule(config, {
                daily_times: (schedule.daily_times ?? []).filter((t) => t !== time),
            }),
        );
    };

    const toggleWeekday = (day) => {
        const days = new Set(schedule.weekly?.days ?? []);
        if (days.has(day)) {
            days.delete(day);
        } else {
            days.add(day);
        }
        setConfig(
            mergeSchedule(config, {
                mode: 'simple',
                weekly: {
                    time: schedule.weekly?.time ?? '08:00',
                    days: [...days].sort((a, b) => a - b),
                },
            }),
        );
    };

    const cronHint = describeCronExpression(schedule.cron);
    const cronLooksInvalid =
        schedule.mode === 'cron' &&
        (schedule.cron ?? '').trim() !== '' &&
        !CRON_PRESETS.some((p) => p.expression === (schedule.cron ?? '').trim()) &&
        (schedule.cron ?? '').trim().split(/\s+/).length < 5;

    const body = (
        <div className="space-y-4">
            {showHeading && (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 className="text-sm font-semibold text-gray-900 dark:text-white">Quando ele acorda</h3>
                        <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            Um evento por fluxo; varredura, horários fixos ou cron complementam na aba Horários.
                        </p>
                    </div>
                </div>
            )}
            <div className={showHeading ? 'flex flex-wrap items-center justify-end gap-2' : ''}>
                {tabs.length > 1 && (
                <nav className="inline-flex w-full rounded-xl bg-gray-100 p-1 dark:bg-gray-800 sm:w-auto" role="tablist">
                    {tabs.map((tab) => (
                        <button
                            key={tab.id}
                            type="button"
                            role="tab"
                            aria-selected={activeTab === tab.id}
                            className={`rounded-lg px-3 py-1.5 text-xs font-medium transition ${
                                activeTab === tab.id
                                    ? 'bg-white text-gray-900 shadow-sm dark:bg-gray-900 dark:text-white'
                                    : 'text-gray-600 hover:text-gray-900 dark:text-gray-400 dark:hover:text-white'
                            }`}
                            onClick={() => setActiveTab(tab.id)}
                        >
                            <span className="mr-1" aria-hidden>
                                {tab.icon}
                            </span>
                            {tab.label}
                        </button>
                    ))}
                </nav>
                )}
            </div>

            {activeTab === 'events' && (
                <MotionPanel className="space-y-4">
                    {eventSelection === 'single' ? (
                        <TriggerEventSelect
                            events={config.events ?? []}
                            onChange={(next) => setConfig({ ...config, events: next })}
                            errors={errors}
                        />
                    ) : (
                        <>
                            <div>
                                <InputLabel value="Buscar evento" />
                                <TextInput
                                    className="mt-1 w-full text-sm"
                                    value={eventQuery}
                                    onChange={(e) => setEventQuery(e.target.value)}
                                    placeholder="Ex.: parceiro, estoque, venda…"
                                />
                            </div>
                            {eventGroups.map((group) => {
                                const q = eventQuery.trim().toLowerCase();
                                const events = group.events.filter((ev) => {
                                    if (!q) {
                                        return true;
                                    }

                                    return ev.label.toLowerCase().includes(q) || ev.value.toLowerCase().includes(q);
                                });
                                if (!events.length) {
                                    return null;
                                }

                                return (
                                    <MotionPanelInner key={group.title}>
                                        <p className="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                            {group.title}
                                        </p>
                                        <section className="grid gap-2 sm:grid-cols-2">
                                            {events.map((ev) => (
                                                <label
                                                    key={ev.value}
                                                    className="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-100 bg-gray-50/80 px-3 py-2 text-sm text-gray-700 transition hover:border-indigo-200 dark:border-gray-700 dark:bg-gray-800/50 dark:text-gray-200 dark:hover:border-indigo-800"
                                                >
                                                    <input
                                                        type="checkbox"
                                                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500"
                                                        checked={config.events?.includes(ev.value)}
                                                        onChange={(e) => toggleEvent(ev.value, e.target.checked)}
                                                    />
                                                    {ev.label}
                                                </label>
                                            ))}
                                        </section>
                                    </MotionPanelInner>
                                );
                            })}
                            <InputError message={errors['trigger_config.events']} />
                        </>
                    )}
                </MotionPanel>
            )}

            {activeTab === 'timing' && (
                <MotionPanel className="space-y-3">
                    <FormSection
                        title="Varredura de pendências"
                        description="Repete o agente enquanto houver documentos pendentes."
                        icon="rotate"
                        tone="sky"
                        defaultOpen
                    >
                        <MotionPillRow>
                            {POLL_OPTIONS.map((opt) => {
                                const selected = (schedule.poll_minutes ?? config.interval_minutes ?? 0) === opt.value;
                                return (
                                    <button
                                        key={opt.value}
                                        type="button"
                                        className={`rounded-full px-3 py-1.5 text-xs font-medium ring-1 transition ${
                                            selected
                                                ? 'bg-indigo-600 text-white ring-indigo-600'
                                                : 'bg-white text-gray-700 ring-gray-200 hover:ring-indigo-300 dark:bg-gray-900 dark:text-gray-200 dark:ring-gray-600'
                                        }`}
                                        onClick={() => setPoll(opt.value)}
                                    >
                                        {opt.label}
                                    </button>
                                );
                            })}
                        </MotionPillRow>
                    </FormSection>

                    <FormSection
                        title="Horários no mesmo dia"
                        description="Um ou mais disparos por dia (fuso da empresa)."
                        icon="clock"
                        tone="indigo"
                        defaultOpen={(schedule.daily_times ?? []).length > 0}
                    >
                        <div className="flex flex-wrap gap-2">
                            {TIME_PRESETS.map((t) => (
                                <button
                                    key={t}
                                    type="button"
                                    className="rounded-lg border border-dashed border-gray-300 px-2 py-1 text-xs text-gray-600 hover:border-indigo-400 hover:text-indigo-700 dark:border-gray-600 dark:text-gray-300"
                                    onClick={() => addDailyTime(t)}
                                >
                                    + {t}
                                </button>
                            ))}
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {(schedule.daily_times ?? []).map((t) => (
                                <span
                                    key={t}
                                    className="inline-flex items-center gap-1 rounded-full bg-indigo-50 px-2.5 py-1 text-xs font-medium text-indigo-800 ring-1 ring-indigo-200 dark:bg-indigo-950/50 dark:text-indigo-200 dark:ring-indigo-800"
                                >
                                    {t}
                                    <button
                                        type="button"
                                        className="text-indigo-500 hover:text-indigo-800"
                                        aria-label={`Remover ${t}`}
                                        onClick={() => removeDailyTime(t)}
                                    >
                                        ×
                                    </button>
                                </span>
                            ))}
                            {(schedule.daily_times ?? []).length === 0 && (
                                <span className="text-xs text-gray-400">Nenhum horário — use atalhos ou o campo abaixo.</span>
                            )}
                        </div>
                        <TextInput
                            type="time"
                            className="mt-3 w-full max-w-xs text-sm"
                            onChange={(e) => e.target.value && addDailyTime(e.target.value)}
                        />
                    </FormSection>

                    <FormSection
                        title="Semanal"
                        description="Dias da semana com um horário fixo."
                        icon="calendar-week"
                        tone="violet"
                        defaultOpen={(schedule.weekly?.days ?? []).length > 0}
                    >
                        <div className="flex flex-wrap gap-1">
                            {WEEKDAYS.map((d) => {
                                const on = schedule.weekly?.days?.includes(d.value);
                                return (
                                    <button
                                        key={d.value}
                                        type="button"
                                        className={`h-9 w-9 rounded-lg text-xs font-semibold ${
                                            on
                                                ? 'bg-indigo-600 text-white'
                                                : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300'
                                        }`}
                                        onClick={() => toggleWeekday(d.value)}
                                    >
                                        {d.label}
                                    </button>
                                );
                            })}
                        </div>
                        <TextInput
                            type="time"
                            className="mt-3 w-full max-w-xs text-sm"
                            value={schedule.weekly?.time ?? ''}
                            onChange={(e) =>
                                setConfig(
                                    mergeSchedule(config, {
                                        mode: 'simple',
                                        weekly: {
                                            days: schedule.weekly?.days?.length ? schedule.weekly.days : [1, 2, 3, 4, 5],
                                            time: e.target.value,
                                        },
                                    }),
                                )
                            }
                        />
                    </FormSection>

                    <FormSection
                        title="A cada hora"
                        description="Dispara no minuto escolhido de cada hora."
                        icon="hourglass-half"
                        tone="amber"
                        defaultOpen={schedule.hourly_minute !== null && schedule.hourly_minute !== undefined && schedule.hourly_minute !== ''}
                    >
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                className={`rounded-full px-3 py-1 text-xs ring-1 ${
                                    schedule.hourly_minute === null || schedule.hourly_minute === undefined || schedule.hourly_minute === ''
                                        ? 'bg-indigo-600 text-white ring-indigo-600'
                                        : 'bg-white ring-gray-200 dark:bg-gray-900 dark:ring-gray-600'
                                }`}
                                onClick={() => setConfig(mergeSchedule(config, { hourly_minute: null, mode: 'simple' }))}
                            >
                                Desligado
                            </button>
                            {HOURLY_MINUTES.map((m) => (
                                <button
                                    key={m}
                                    type="button"
                                    className={`rounded-full px-3 py-1 text-xs ring-1 ${
                                        schedule.hourly_minute === m
                                            ? 'bg-indigo-600 text-white ring-indigo-600'
                                            : 'bg-white ring-gray-200 dark:bg-gray-900 dark:ring-gray-600'
                                    }`}
                                    onClick={() => setConfig(mergeSchedule(config, { hourly_minute: m, mode: 'simple' }))}
                                >
                                    :{String(m).padStart(2, '0')}
                                </button>
                            ))}
                        </div>
                    </FormSection>
                </MotionPanel>
            )}

            {activeTab === 'cron' && (
                <MotionPanel className="space-y-4">
                    <div className="rounded-xl border border-amber-200/80 bg-amber-50/80 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-100">
                        Formato de 5 campos: <code className="font-mono">minuto hora dia mês dia-da-semana</code>. Ex.:{' '}
                        <code className="font-mono">0 8 * * 1-5</code> = dias úteis às 8h.
                    </div>

                    <div className="grid gap-2 sm:grid-cols-2">
                        {CRON_PRESETS.map((preset) => {
                            const selected = schedule.mode === 'cron' && schedule.cron === preset.expression;
                            return (
                                <button
                                    key={preset.id}
                                    type="button"
                                    className={`rounded-xl border px-3 py-3 text-left transition ${
                                        selected
                                            ? 'border-indigo-500 bg-indigo-50/80 dark:border-indigo-500 dark:bg-indigo-950/40'
                                            : 'border-gray-200 bg-white hover:border-indigo-300 dark:border-gray-700 dark:bg-gray-900/80'
                                    }`}
                                    onClick={() =>
                                        setConfig(
                                            mergeSchedule(config, {
                                                mode: 'cron',
                                                cron: preset.expression,
                                            }),
                                        )
                                    }
                                >
                                    <p className="text-sm font-medium text-gray-900 dark:text-white">{preset.label}</p>
                                    <p className="mt-0.5 font-mono text-xs text-gray-500 dark:text-gray-400">{preset.expression}</p>
                                    <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{preset.hint}</p>
                                </button>
                            );
                        })}
                    </div>

                    <button
                        type="button"
                        className={`text-sm font-medium ${
                            schedule.mode === 'cron' ? 'text-indigo-600' : 'text-gray-500 underline'
                        }`}
                        onClick={() => setConfig(mergeSchedule(config, { mode: 'cron', cron: schedule.cron ?? '0 8 * * 1-5' }))}
                    >
                        {schedule.mode === 'cron' ? 'Modo cron ativo' : 'Ativar modo cron personalizado'}
                    </button>

                    {schedule.mode === 'cron' && (
                        <>
                            <div>
                                <InputLabel value="Expressão cron" />
                                <TextInput
                                    className="mt-1 w-full font-mono text-sm"
                                    value={schedule.cron ?? ''}
                                    onChange={(e) =>
                                        setConfig(
                                            mergeSchedule(config, {
                                                mode: 'cron',
                                                cron: e.target.value,
                                            }),
                                        )
                                    }
                                    placeholder="0 8 * * 1-5"
                                    hasError={Boolean(errors['trigger_config.schedule.cron']) || cronLooksInvalid}
                                />
                                <p className={`mt-1 text-xs ${cronLooksInvalid ? 'text-red-600' : 'text-gray-500 dark:text-gray-400'}`}>
                                    {cronLooksInvalid ? 'A expressão parece incompleta ou inválida.' : cronHint}
                                </p>
                                <InputError message={errors['trigger_config.schedule.cron']} className="mt-1" />
                            </div>
                            <button
                                type="button"
                                className="text-xs text-gray-500 underline hover:text-gray-700 dark:hover:text-gray-300"
                                onClick={() => setConfig(mergeSchedule(config, { mode: 'simple', cron: null }))}
                            >
                                Voltar só para horários simples
                            </button>
                        </>
                    )}
                </MotionPanel>
            )}
        </div>
    );

    if (variant === 'plain') {
        return body;
    }

    return <MotionFieldSet className="space-y-4">{body}</MotionFieldSet>;
}

function MotionFieldSet({ className, children }) {
    return (
        <section className={`rounded-2xl border border-gray-200 bg-white/80 p-4 shadow-sm dark:border-gray-700 dark:bg-gray-900/80 ${className ?? ''}`}>
            {children}
        </section>
    );
}

function MotionPanel({ className, children }) {
    return <div className={className}>{children}</div>;
}

function MotionPanelInner({ children }) {
    return (
        <MotionPanel className="rounded-xl border border-gray-100 bg-gray-50/60 p-3 dark:border-gray-700 dark:bg-gray-800/40">
            {children}
        </MotionPanel>
    );
}

function MotionPillRow({ className, children }) {
    return <MotionPanel className={`flex flex-wrap gap-2 ${className ?? ''}`}>{children}</MotionPanel>;
}
