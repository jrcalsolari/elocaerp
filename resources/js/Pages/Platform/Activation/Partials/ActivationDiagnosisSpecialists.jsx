import { useEffect, useMemo, useState } from 'react';

const VERDICT = {
    clear: {
        label: 'OK',
        short: 'Conferido',
        className: 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200',
        active: 'border-emerald-500 ring-1 ring-emerald-400',
    },
    corrected: {
        label: 'Corrigido',
        short: 'Corrigido',
        className: 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
        active: 'border-sky-500 ring-1 ring-sky-400',
    },
    attention: {
        label: 'Decisão',
        short: 'Decisão',
        className: 'border-amber-200 bg-amber-50 text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100',
        active: 'border-amber-500 ring-1 ring-amber-400',
    },
    disputed: {
        label: 'Diverge',
        short: 'Divergente',
        className: 'border-rose-200 bg-rose-50 text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200',
        active: 'border-rose-500 ring-1 ring-rose-400',
    },
};

function pickInitial(specialists) {
    const priority = specialists.find((s) => s.verdict === 'disputed' || s.verdict === 'attention');

    return priority?.key ?? specialists[0]?.key ?? null;
}

export function useActivationSpecialistSelection(specialistReviews) {
    const specialists = specialistReviews?.specialists ?? [];
    const initial = useMemo(() => pickInitial(specialists), [specialists]);
    const [selectedKey, setSelectedKey] = useState(initial);

    useEffect(() => {
        setSelectedKey(initial);
    }, [initial, specialistReviews?.headline]);

    return { specialists, selectedKey, setSelectedKey };
}

export function ActivationDiagnosisSpecialistStrip({ specialists, selectedKey, onSelect }) {
    if (!specialists?.length) {
        return null;
    }

    return (
        <motionStrip specialists={specialists} selectedKey={selectedKey} onSelect={onSelect} />
    );
}

export function ActivationDiagnosisSpecialistDetail({ specialists, selectedKey }) {
    if (!specialists?.length) {
        return null;
    }

    const selected = specialists.find((s) => s.key === selectedKey) ?? specialists[0];
    const tone = VERDICT[selected?.verdict] ?? VERDICT.attention;

    return <DetailPanel specialist={selected} tone={tone} />;
}

export default function ActivationDiagnosisSpecialists({ specialistReviews, headline = null, compact = false }) {
    const { specialists, selectedKey, setSelectedKey } = useActivationSpecialistSelection(specialistReviews);

    if (specialists.length === 0) {
        return null;
    }

    const selected = specialists.find((s) => s.key === selectedKey) ?? specialists[0];
    const tone = VERDICT[selected?.verdict] ?? VERDICT.attention;

    const body = (
        <>
            {headline && <p className="text-sm text-slate-600 dark:text-slate-300">{headline}</p>}
            <motionStrip specialists={specialists} selectedKey={selected?.key} onSelect={setSelectedKey} />
            <DetailPanel specialist={selected} tone={tone} />
        </>
    );

    if (compact) {
        return <div className="space-y-3">{body}</div>;
    }

    return <section className="space-y-3">{body}</section>;
}

function motionStrip({ specialists, selectedKey, onSelect }) {
    return (
        <div className="flex flex-wrap gap-2" role="tablist" aria-label="Especialistas fiscais">
            {specialists.map((specialist) => {
                const tone = VERDICT[specialist.verdict] ?? VERDICT.attention;
                const isActive = specialist.key === selectedKey;

                return (
                    <button
                        key={specialist.key}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        onClick={() => onSelect(specialist.key)}
                        className={`rounded-lg border px-2.5 py-1.5 text-left text-xs transition ${tone.className} ${
                            isActive ? tone.active : 'opacity-90 hover:opacity-100'
                        }`}
                    >
                        <span className="font-semibold">{specialist.title}</span>
                        <span className="ml-1.5 font-medium opacity-80">· {tone.short}</span>
                    </button>
                );
            })}
        </div>
    );
}

function DetailPanel({ specialist, tone }) {
    if (!specialist) {
        return null;
    }

    return (
        <article className="rounded-xl border border-slate-200/80 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900/70">
            <motionHeader specialist={specialist} tone={tone} />
            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">{specialist.mandate}</p>
            <p className="mt-2 text-sm text-slate-700 dark:text-slate-200">{specialist.summary}</p>
            {specialist.reviewer && (
                <p
                    className={`mt-2 text-xs ${
                        specialist.reviewer.agrees ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'
                    }`}
                >
                    {specialist.reviewer.title}: {specialist.reviewer.summary}
                </p>
            )}
            {(specialist.items ?? []).length > 0 && (
                <ul className="mt-3 space-y-1.5">
                    {specialist.items.map((item, index) => (
                        <li key={`${specialist.key}-${index}`} className="rounded-md bg-slate-50 px-2.5 py-1.5 text-sm dark:bg-slate-800/60">
                            <p className="font-medium text-slate-900 dark:text-slate-100">
                                {item.title}
                                {item.count > 0 ? (
                                    <span className="ml-1 font-normal text-slate-500">· {item.count} ocorrência(s)</span>
                                ) : null}
                            </p>
                            {item.detail && <p className="mt-0.5 text-slate-600 dark:text-slate-300">{item.detail}</p>}
                        </li>
                    ))}
                </ul>
            )}
        </article>
    );
}

function motionHeader({ specialist, tone }) {
    return (
        <div className="flex items-start justify-between gap-2">
            <h3 className="text-sm font-semibold text-slate-900 dark:text-white">{specialist.title}</h3>
            <span className={`shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold ${tone.className}`}>{tone.label}</span>
        </div>
    );
}