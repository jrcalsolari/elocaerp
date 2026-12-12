import Icon from '@/Components/Icon';
import { useState } from 'react';
import CorrectionButton from './CorrectionButton';
import PreventRecurrenceButton from './PreventRecurrenceButton';
import { SEVERITY_META } from './format';
import { RecordLinks } from './RecordLink';

function FailedCheck({ check }) {
    const severity = SEVERITY_META[check.severity] ?? SEVERITY_META.medium;

    return (
        <li className="relative overflow-hidden rounded-xl border border-gray-200 bg-white pl-3 dark:border-gray-700 dark:bg-gray-900">
            <span aria-hidden className={`absolute inset-y-0 left-0 w-1 ${severity.bar}`} />
            <div className="space-y-1.5 p-3">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ring-1 ${severity.className}`}>{severity.label}</span>
                    {check.count > 0 && <span className="text-[10px] font-medium text-gray-400">{check.count} ocorrência(s)</span>}
                </div>
                <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{check.label}</p>
                <p className="text-xs text-gray-600 dark:text-gray-300">{check.summary}</p>
                {check.explanation && <p className="text-xs text-gray-700 dark:text-gray-200">{check.explanation}</p>}
                {check.impact && <p className="text-xs text-gray-700 dark:text-gray-200"><span className="font-semibold">Impacto: </span>{check.impact}</p>}
                {check.recommendation && (
                    <p className="rounded-lg bg-indigo-50/70 px-2.5 py-1.5 text-xs text-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100">
                        <Icon name="lightbulb" className="mr-1 text-[10px]" />
                        {check.recommendation}
                    </p>
                )}
                <RecordLinks records={check.records} />
                <div className="flex flex-wrap gap-1.5">
                    <CorrectionButton correction={check.correction} />
                    <PreventRecurrenceButton title={check.label} probeRef={check.check_ref} detail={check.summary} />
                </div>
            </div>
        </li>
    );
}

/**
 * Relatório do Auditar: verificações reais (montadas pelo servidor), reprovadas primeiro, com correção sob aprovação.
 */
export default function AuditReportBlock({ block }) {
    const [showPassed, setShowPassed] = useState(false);
    const failed = block.checks.filter((check) => check.status === 'failed');
    const passed = block.checks.filter((check) => check.status === 'passed');
    const { total, failed: failedCount } = block.counts;

    return (
        <section className="space-y-2.5">
            <div className="flex items-center gap-3 rounded-xl border border-gray-200 bg-white p-3 dark:border-gray-700 dark:bg-gray-900">
                <span className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl text-white shadow-sm ${failedCount > 0 ? 'bg-gradient-to-br from-amber-500 to-orange-600' : 'bg-gradient-to-br from-emerald-500 to-teal-600'}`}>
                    <Icon name={failedCount > 0 ? 'shield-halved' : 'shield'} />
                </span>
                <div className="min-w-0">
                    <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">
                        {failedCount > 0 ? `${failedCount} de ${total} verificações com inconsistência` : `${total} verificações aprovadas`}
                    </p>
                    {block.summary && <p className="text-xs text-gray-600 dark:text-gray-300">{block.summary}</p>}
                </div>
            </div>

            {failed.length > 0 && <ul className="space-y-2">{failed.map((check) => <FailedCheck key={check.check_ref} check={check} />)}</ul>}

            {passed.length > 0 && (
                <div className="rounded-xl border border-dashed border-gray-300 bg-white/60 p-3 dark:border-gray-700 dark:bg-gray-900/40">
                    <button
                        type="button"
                        onClick={() => setShowPassed((value) => ! value)}
                        aria-expanded={showPassed}
                        className="flex w-full items-center justify-between text-[11px] font-semibold uppercase tracking-wider text-gray-500"
                    >
                        <span className="flex items-center gap-1.5"><Icon name="circle-check" className="text-emerald-500" />{passed.length} aprovada(s)</span>
                        <Icon name={showPassed ? 'chevron-up' : 'chevron-down'} className="text-[9px]" />
                    </button>
                    {showPassed && (
                        <ul className="mt-2 space-y-1 text-xs text-gray-700 dark:text-gray-200">
                            {passed.map((check) => (
                                <li key={check.check_ref} className="flex gap-1.5">
                                    <Icon name="check" className="mt-0.5 text-[9px] text-emerald-500" />
                                    <span><span className="font-medium">{check.label}</span> — {check.summary}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}

            {block.not_checked?.length > 0 && (
                <ul className="space-y-0.5 text-[11px] text-gray-500">
                    {block.not_checked.map((item) => <li key={item} className="flex gap-1.5"><Icon name="minus" className="mt-0.5 text-[9px]" />Não verificado: {item}</li>)}
                </ul>
            )}
        </section>
    );
}
