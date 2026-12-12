import Icon from '@/Components/Icon';
import { useState } from 'react';
import { RecordLinks } from './RecordLink';

const PRIORITY = {
    high: { label: 'Prioridade alta', className: 'bg-indigo-600 text-white' },
    medium: { label: 'Prioridade média', className: 'bg-indigo-100 text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200' },
    low: { label: 'Prioridade baixa', className: 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300' },
};

function Section({ icon, title, items, className = 'text-gray-600 dark:text-gray-300' }) {
    if (! items?.length) {
        return null;
    }

    return (
        <div>
            <p className="text-[11px] font-semibold text-gray-500"><Icon name={icon} className="mr-1 text-[9px]" />{title}</p>
            <ul className={`mt-0.5 list-inside list-disc space-y-0.5 text-xs ${className}`}>
                {items.map((item) => <li key={item}>{item}</li>)}
            </ul>
        </div>
    );
}

/**
 * Recomendação fundamentada: o que fazer, por quê, benefício, evidências, riscos e alternativas.
 */
export default function RecommendationCard({ block }) {
    const [expanded, setExpanded] = useState(false);
    const priority = PRIORITY[block.priority];
    const hasDetails = block.evidence?.length || block.risks?.length || block.alternatives?.length;

    return (
        <article className="rounded-xl border border-gray-200 bg-white p-3 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <div className="flex items-start gap-2.5">
                <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-gradient-to-br from-yellow-400 to-amber-500 text-white shadow-sm shadow-amber-500/30">
                    <Icon name="lightbulb" className="text-sm" />
                </span>
                <div className="min-w-0 flex-1 space-y-1.5">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{block.title}</h4>
                        {priority && <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${priority.className}`}>{priority.label}</span>}
                    </div>
                    <p className="text-xs font-medium text-gray-800 dark:text-gray-100">{block.what}</p>
                    <p className="text-xs text-gray-600 dark:text-gray-300">{block.why}</p>
                    {block.benefit && (
                        <p className="rounded-lg bg-emerald-50/80 px-2.5 py-1.5 text-xs text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-100">
                            <Icon name="arrow-trend-up" className="mr-1 text-[10px]" />
                            {block.benefit}
                        </p>
                    )}
                    <RecordLinks records={block.records} />
                    {hasDetails && (
                        <button
                            type="button"
                            onClick={() => setExpanded((value) => ! value)}
                            aria-expanded={expanded}
                            className="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-300"
                        >
                            <Icon name={expanded ? 'chevron-up' : 'chevron-down'} className="text-[9px]" />
                            {expanded ? 'Ocultar detalhes' : 'Evidências, riscos e alternativas'}
                        </button>
                    )}
                    {expanded && (
                        <div className="space-y-2 border-t border-gray-100 pt-2 dark:border-gray-800">
                            <Section icon="database" title="Evidências" items={block.evidence} />
                            <Section icon="triangle-exclamation" title="Riscos" items={block.risks} className="text-amber-800 dark:text-amber-200" />
                            <Section icon="code-branch" title="Alternativas" items={block.alternatives} />
                        </div>
                    )}
                </div>
            </div>
        </article>
    );
}
