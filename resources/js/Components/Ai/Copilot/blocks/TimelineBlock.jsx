import Icon from '@/Components/Icon';
import { useMemo, useState } from 'react';
import { formatBlockValue } from './format';
import { RecordLinks } from './RecordLink';

const KIND_META = {
    created: { icon: 'plus', className: 'bg-indigo-500' },
    change: { icon: 'pen', className: 'bg-sky-500' },
    status: { icon: 'arrow-right-arrow-left', className: 'bg-violet-500' },
    financial: { icon: 'dollar-sign', className: 'bg-emerald-500' },
    operation: { icon: 'truck', className: 'bg-amber-500' },
    maintenance: { icon: 'screwdriver-wrench', className: 'bg-orange-500' },
    fiscal: { icon: 'file-invoice', className: 'bg-teal-500' },
    stock: { icon: 'boxes-stacked', className: 'bg-cyan-500' },
    comment: { icon: 'comment', className: 'bg-gray-500' },
    document: { icon: 'file-lines', className: 'bg-indigo-400' },
};

const dateFormat = new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: 'short', year: 'numeric' });
const timeFormat = new Intl.DateTimeFormat('pt-BR', { hour: '2-digit', minute: '2-digit' });

function displayValue(value) {
    if (value === null || value === undefined || value === '') {
        return '—';
    }

    if (typeof value === 'boolean') {
        return value ? 'Sim' : 'Não';
    }

    return String(value);
}

function TimelineEvent({ event }) {
    const meta = KIND_META[event.kind] ?? KIND_META.change;
    const at = new Date(event.at);

    return (
        <li className="relative pl-7">
            <span className={`absolute left-0 top-0.5 flex h-5 w-5 items-center justify-center rounded-full text-[9px] text-white ring-4 ring-white dark:ring-gray-900 ${meta.className}`}>
                <Icon name={meta.icon} />
            </span>
            <div className={`rounded-lg px-2.5 py-1.5 ${event.highlight ? 'border border-amber-200 bg-amber-50/80 dark:border-amber-900 dark:bg-amber-950/30' : ''}`}>
                <div className="flex flex-wrap items-baseline justify-between gap-x-2">
                    <p className="text-xs font-semibold text-gray-900 dark:text-gray-100">
                        {event.highlight && <Icon name="star" className="mr-1 text-[9px] text-amber-500" />}
                        {event.title}
                    </p>
                    <p className="text-[10px] tabular-nums text-gray-400">{timeFormat.format(at)}{event.actor ? ` · ${event.actor}` : ''}</p>
                </div>
                {event.changes?.length > 0 && (
                    <ul className="mt-1 space-y-0.5 text-[11px] text-gray-600 dark:text-gray-300">
                        {event.changes.map((change) => (
                            <li key={change.field}>
                                <span className="font-medium">{change.label}:</span>{' '}
                                {change.from !== undefined && change.from !== null && <><span className="text-gray-400 line-through">{displayValue(change.from)}</span> → </>}
                                <span>{displayValue(change.to)}</span>
                            </li>
                        ))}
                    </ul>
                )}
                {event.amount !== undefined && <p className="text-[11px] font-medium tabular-nums text-gray-700 dark:text-gray-200">{formatBlockValue(event.amount, 'currency')}</p>}
                {event.notes && <p className="text-[11px] text-gray-500">{event.notes}</p>}
                {event.why && <p className="mt-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-200">{event.why}</p>}
                {event.records?.length > 0 && <div className="mt-1"><RecordLinks records={event.records} /></div>}
            </div>
        </li>
    );
}

/**
 * Linha do tempo real do registro (montada pelo servidor), agrupada por dia, com os destaques escolhidos pelo copiloto.
 */
export default function TimelineBlock({ block }) {
    const [onlyHighlights, setOnlyHighlights] = useState(block.events.some((event) => event.highlight) && block.events.length > 12);

    const groups = useMemo(() => {
        const visible = onlyHighlights ? block.events.filter((event) => event.highlight) : block.events;
        const byDay = new Map();

        [...visible].reverse().forEach((event) => {
            const day = dateFormat.format(new Date(event.at));
            byDay.set(day, [...(byDay.get(day) ?? []), event]);
        });

        return [...byDay.entries()];
    }, [block.events, onlyHighlights]);

    const hasHighlights = block.events.some((event) => event.highlight);

    return (
        <section className="space-y-2.5 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
            <div className="flex items-center justify-between gap-2">
                <p className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                    <Icon name="clock-rotate-left" className="text-[10px]" />
                    {block.title}
                </p>
                {hasHighlights && (
                    <button
                        type="button"
                        onClick={() => setOnlyHighlights((value) => ! value)}
                        className="text-[11px] font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-300"
                    >
                        {onlyHighlights ? `Ver todos (${block.events.length})` : 'Só destaques'}
                    </button>
                )}
            </div>
            {block.narrative && <p className="text-xs leading-relaxed text-gray-700 dark:text-gray-200">{block.narrative}</p>}
            <div className="max-h-[28rem] space-y-3 overflow-y-auto pr-1">
                {groups.map(([day, events]) => (
                    <div key={day}>
                        <p className="mb-1.5 text-[10px] font-semibold uppercase tracking-wide text-gray-400">{day}</p>
                        <ol className="relative space-y-2 before:absolute before:bottom-1 before:left-2.5 before:top-1 before:w-px before:bg-gray-200 dark:before:bg-gray-700">
                            {events.map((event) => <TimelineEvent key={event.id} event={event} />)}
                        </ol>
                    </div>
                ))}
            </div>
            <p className="text-[10px] text-gray-400">
                Fontes: {block.sources?.join(', ')}.
                {block.omitted ? ` ${block.omitted} evento(s) mais antigos omitidos.` : ''}
            </p>
        </section>
    );
}
