import Chart from '@/Components/Chart';
import Icon from '@/Components/Icon';
import { useState } from 'react';
import { AMOUNT_CLASS_META, CATEGORY_LABELS, SEVERITY_META, formatBlockValue } from './format';
import AgentCreatedBlock from './AgentCreatedBlock';
import AgentProposalBlock from './AgentProposalBlock';
import AuditReportBlock from './AuditReportBlock';
import CorrectionButton from './CorrectionButton';
import InteractiveToolBlock from './InteractiveToolBlock';
import PreventRecurrenceButton from './PreventRecurrenceButton';
import { RecordLinks } from './RecordLink';
import RecommendationCard from './RecommendationCard';
import SimulatorBlock from './SimulatorBlock';
import TimelineBlock from './TimelineBlock';

function BlockTitle({ icon, children }) {
    if (! children) {
        return null;
    }

    return (
        <p className="mb-2 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
            {icon && <Icon name={icon} className="text-[10px]" />}
            {children}
        </p>
    );
}

function TextList({ items, className = '' }) {
    if (! Array.isArray(items) || items.length === 0) {
        return null;
    }

    return (
        <ul className={`list-inside list-disc space-y-0.5 text-xs text-gray-600 dark:text-gray-300 ${className}`}>
            {items.map((item) => <li key={item}>{item}</li>)}
        </ul>
    );
}

function FindingCard({ block }) {
    const [expanded, setExpanded] = useState(false);
    const severity = SEVERITY_META[block.severity] ?? SEVERITY_META.info;
    const hasDetails = (block.evidence?.length ?? 0) > 0 || block.impact || block.recommendation;

    return (
        <article className="relative overflow-hidden rounded-xl border border-gray-200 bg-white pl-3 shadow-sm dark:border-gray-700 dark:bg-gray-900">
            <span aria-hidden className={`absolute inset-y-0 left-0 w-1 ${severity.bar}`} />
            <div className="space-y-2 p-3">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ${severity.className}`}>{severity.label}</span>
                    <span className="text-[10px] font-medium uppercase tracking-wide text-gray-400">{CATEGORY_LABELS[block.category] ?? block.category}</span>
                </div>
                <h4 className="text-sm font-semibold text-gray-900 dark:text-gray-100">{block.title}</h4>
                <p className="text-xs leading-relaxed text-gray-600 dark:text-gray-300">{block.explanation}</p>
                <RecordLinks records={block.records} />
                {(block.correction || block.recurrence_candidate) && (
                    <div className="flex flex-wrap gap-1.5">
                        <CorrectionButton correction={block.correction} />
                        {block.recurrence_candidate && (
                            <PreventRecurrenceButton title={block.title} probeRef={block.probe_ref} detail={block.explanation} />
                        )}
                    </div>
                )}
                {hasDetails && (
                    <button
                        type="button"
                        onClick={() => setExpanded((value) => ! value)}
                        aria-expanded={expanded}
                        className="inline-flex items-center gap-1 text-[11px] font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-300"
                    >
                        <Icon name={expanded ? 'chevron-up' : 'chevron-down'} className="text-[9px]" />
                        {expanded ? 'Ocultar detalhes' : 'Ver evidências e recomendação'}
                    </button>
                )}
                {expanded && (
                    <div className="space-y-2 border-t border-gray-100 pt-2 dark:border-gray-800">
                        {block.impact && (
                            <p className="text-xs text-gray-700 dark:text-gray-200"><span className="font-semibold">Impacto: </span>{block.impact}</p>
                        )}
                        {block.evidence?.length > 0 && (
                            <div>
                                <p className="text-[11px] font-semibold text-gray-500">Evidências</p>
                                <TextList items={block.evidence} />
                            </div>
                        )}
                        {block.recommendation && (
                            <p className="rounded-lg bg-indigo-50/70 px-2.5 py-2 text-xs text-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100">
                                <Icon name="lightbulb" className="mr-1 text-[10px]" />
                                {block.recommendation}
                            </p>
                        )}
                        {block.action && <p className="text-[11px] text-gray-500">Próximo passo: {block.action}</p>}
                    </div>
                )}
            </div>
        </article>
    );
}

function KpiGroup({ block }) {
    return (
        <section>
            <BlockTitle icon="chart-simple">{block.title}</BlockTitle>
            <div className="grid grid-cols-2 gap-2">
                {block.items.map((item) => (
                    <div key={item.label} className="rounded-xl border border-gray-200 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                        <p className="truncate text-[10px] font-medium uppercase tracking-wide text-gray-500">{item.label}</p>
                        <p className="mt-0.5 text-base font-semibold tabular-nums text-gray-900 dark:text-gray-100">{formatBlockValue(item.value, item.format)}</p>
                        {item.hint && <p className="text-[10px] text-gray-400">{item.hint}</p>}
                    </div>
                ))}
            </div>
        </section>
    );
}

const EVIDENCE_ICON = { fact: 'circle-check', data: 'database', event: 'clock' };

function EvidenceList({ block }) {
    return (
        <section>
            <BlockTitle icon="list-check">{block.title ?? 'Evidências'}</BlockTitle>
            <ul className="space-y-1.5">
                {block.items.map((item, index) => (
                    <li key={`${item.text}-${index}`} className="flex gap-2 rounded-lg bg-white/70 px-2.5 py-1.5 text-xs text-gray-700 dark:bg-gray-900/60 dark:text-gray-200">
                        <Icon name={EVIDENCE_ICON[item.kind] ?? 'circle-check'} className="mt-0.5 shrink-0 text-[10px] text-gray-400" />
                        <div className="min-w-0 space-y-1">
                            <p>{item.text}</p>
                            <RecordLinks records={item.records} />
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function ComparisonTable({ block }) {
    return (
        <section>
            <BlockTitle icon="table">{block.title}</BlockTitle>
            <div className="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table className="min-w-full text-xs">
                    <thead className="bg-gray-50 dark:bg-gray-800">
                        <tr>
                            <th className="px-2.5 py-1.5 text-left font-semibold text-gray-500" />
                            {block.columns.map((column) => (
                                <th key={column} className="px-2.5 py-1.5 text-right font-semibold text-gray-500">{column}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                        {block.rows.map((row) => (
                            <tr key={row.label}>
                                <td className="px-2.5 py-1.5 font-medium text-gray-700 dark:text-gray-200">{row.label}</td>
                                {row.values.map((value, index) => (
                                    <td key={index} className="px-2.5 py-1.5 text-right tabular-nums text-gray-900 dark:text-gray-100">
                                        {typeof value === 'number' ? formatBlockValue(value, block.format) : value}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

function ChartBlock({ block }) {
    return (
        <Chart
            chartType={block.chart_type === 'line' ? 'line' : 'bar'}
            title={block.title}
            categories={block.categories}
            series={block.series.map((item) => ({ label: item.name, data: item.data.map((value) => value ?? 0) }))}
            format={block.format}
            height={240}
        />
    );
}

const HYPOTHESIS_META = {
    proven: { label: 'Fato comprovado', icon: 'circle-check', className: 'text-emerald-700 bg-emerald-50 dark:bg-emerald-950/40 dark:text-emerald-200' },
    hypothesis: { label: 'Hipótese provável', icon: 'circle-question', className: 'text-amber-800 bg-amber-50 dark:bg-amber-950/40 dark:text-amber-200' },
    discarded: { label: 'Descartada pelos dados', icon: 'circle-xmark', className: 'text-slate-600 bg-slate-100 dark:bg-slate-800 dark:text-slate-300' },
    insufficient: { label: 'Informação insuficiente', icon: 'circle-minus', className: 'text-gray-600 bg-gray-100 dark:bg-gray-800 dark:text-gray-300' },
};

function HypothesisList({ block }) {
    return (
        <section>
            <BlockTitle icon="magnifying-glass">{block.title ?? 'Hipóteses'}</BlockTitle>
            <ol className="space-y-2">
                {block.items.map((item, index) => {
                    const meta = HYPOTHESIS_META[item.status] ?? HYPOTHESIS_META.insufficient;

                    return (
                        <li key={`${item.statement}-${index}`} className="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                            <span className={`inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold ${meta.className}`}>
                                <Icon name={meta.icon} className="text-[9px]" />
                                {meta.label}
                            </span>
                            <p className="mt-1.5 text-sm text-gray-800 dark:text-gray-100">{item.statement}</p>
                            <TextList items={item.evidence} className="mt-1" />
                            <div className="mt-1.5"><RecordLinks records={item.records} /></div>
                        </li>
                    );
                })}
            </ol>
        </section>
    );
}

const RECOVERY_LABEL = { high: 'Alta chance', medium: 'Média chance', low: 'Baixa chance' };

function MoneyPanel({ block }) {
    const totals = Object.entries(block.totals_by_class ?? {});

    return (
        <section className="space-y-2">
            <BlockTitle icon="sack-dollar">Dinheiro encontrado</BlockTitle>
            <div className="grid grid-cols-2 gap-2">
                {totals.map(([amountClass, total]) => {
                    const meta = AMOUNT_CLASS_META[amountClass];

                    return (
                        <div key={amountClass} className="rounded-xl border border-gray-200 bg-white px-3 py-2 dark:border-gray-700 dark:bg-gray-900">
                            <p className="text-[10px] font-semibold uppercase tracking-wide text-gray-500">{meta?.label ?? amountClass}</p>
                            <p className={`text-base font-bold tabular-nums ${meta?.className ?? ''}`}>{formatBlockValue(total, 'currency')}</p>
                            {meta?.hint && <p className="text-[10px] text-gray-400">{meta.hint}</p>}
                        </div>
                    );
                })}
            </div>
            {totals.length > 1 && (
                <p className="text-[10px] text-gray-400">Os totais ficam separados por tipo: valores confirmados, recuperáveis e estimados não são somados.</p>
            )}
            <ul className="space-y-2">
                {block.items.map((item) => (
                    <li key={item.probe_ref} className="rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                        <div className="flex items-start justify-between gap-2">
                            <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{item.title}</p>
                            <p className={`shrink-0 text-sm font-bold tabular-nums ${AMOUNT_CLASS_META[item.amount_class]?.className ?? ''}`}>
                                {formatBlockValue(item.amount, 'currency')}
                            </p>
                        </div>
                        <p className="text-[10px] font-medium text-gray-400">
                            {AMOUNT_CLASS_META[item.amount_class]?.label}
                            {item.recovery ? ` · ${RECOVERY_LABEL[item.recovery]}` : ''}
                        </p>
                        {item.explanation && <p className="mt-1 text-xs text-gray-600 dark:text-gray-300">{item.explanation}</p>}
                        {item.assumptions?.length > 0 && <TextList items={item.assumptions} className="mt-1 text-[11px] text-gray-500" />}
                        {item.action && <p className="mt-1 text-[11px] text-indigo-700 dark:text-indigo-300">Ação: {item.action}</p>}
                        <div className="mt-1.5"><RecordLinks records={item.records} /></div>
                        <div className="mt-2 flex flex-wrap gap-1.5">
                            {item.correction && <CorrectionButton correction={item.correction} />}
                            <PreventRecurrenceButton title={item.title} probeRef={item.probe_ref} detail={item.explanation} />
                        </div>
                    </li>
                ))}
            </ul>
        </section>
    );
}

function AnalysisCoverage({ block }) {
    return (
        <section className="rounded-xl border border-dashed border-gray-300 bg-white/60 p-3 dark:border-gray-700 dark:bg-gray-900/40">
            <BlockTitle icon="list-check">O que foi verificado</BlockTitle>
            {block.checked?.length > 0 && (
                <ul className="space-y-0.5 text-xs text-gray-700 dark:text-gray-200">
                    {block.checked.map((entry) => {
                        const item = typeof entry === 'string' ? { label: entry, status: 'ok' } : entry;
                        const attention = item.status === 'attention';

                        return (
                            <li key={item.label} className="flex gap-1.5">
                                <Icon
                                    name={attention ? 'triangle-exclamation' : 'check'}
                                    className={`mt-0.5 text-[9px] ${attention ? 'text-amber-500' : 'text-emerald-500'}`}
                                />
                                <span>
                                    {item.label}
                                    {attention && <span className="ml-1 font-medium text-amber-700 dark:text-amber-300">· requer atenção</span>}
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}
            {block.not_checked?.length > 0 && (
                <ul className="mt-1.5 space-y-0.5 text-xs text-gray-500">
                    {block.not_checked.map((item) => (
                        <li key={item} className="flex gap-1.5"><Icon name="minus" className="mt-0.5 text-[9px]" />{item}</li>
                    ))}
                </ul>
            )}
            {block.note && <p className="mt-2 text-[11px] text-gray-500">{block.note}</p>}
        </section>
    );
}

const RENDERERS = {
    finding_card: FindingCard,
    kpi_group: KpiGroup,
    evidence_list: EvidenceList,
    comparison_table: ComparisonTable,
    chart: ChartBlock,
    hypothesis_list: HypothesisList,
    money_panel: MoneyPanel,
    simulator: SimulatorBlock,
    analysis_coverage: AnalysisCoverage,
    audit_report: AuditReportBlock,
    timeline: TimelineBlock,
    recommendation_card: RecommendationCard,
    agent_proposal: AgentProposalBlock,
    agent_created: AgentCreatedBlock,
    interactive_tool: InteractiveToolBlock,
};

/**
 * Renderiza os blocos estruturados validados pelo servidor. Tipo fora da allowlist não renderiza nada.
 */
export default function CopilotResultBlocks({ blocks, messageId = null }) {
    if (! Array.isArray(blocks) || blocks.length === 0) {
        return null;
    }

    return (
        <div className="mt-3 space-y-3">
            {blocks.map((block, index) => {
                const Renderer = RENDERERS[block?.type];

                return Renderer ? <Renderer key={`${block.type}-${index}`} block={block} source={{ messageId, index }} /> : null;
            })}
        </div>
    );
}
