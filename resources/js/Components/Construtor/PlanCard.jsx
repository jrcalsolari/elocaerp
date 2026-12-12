import Icon from '@/Components/Icon';

export const SECTION_META = {
    header: { icon: 'heading', label: 'Cabeçalho' },
    filters: { icon: 'filter', label: 'Filtros' },
    kpis: { icon: 'gauge-high', label: 'Indicadores' },
    chart: { icon: 'chart-column', label: 'Gráfico' },
    table: { icon: 'table', label: 'Tabela' },
    form: { icon: 'pen-to-square', label: 'Formulário' },
    kanban: { icon: 'table-columns', label: 'Kanban' },
    detail: { icon: 'id-card', label: 'Detalhes' },
    actions: { icon: 'bolt', label: 'Ações' },
    text: { icon: 'align-left', label: 'Conteúdo' },
};

/**
 * Plano estruturado proposto pelo agente, para o usuário revisar antes da construção.
 */
export default function PlanCard({ plan, onShowPreview }) {
    if (!plan) {
        return null;
    }

    return (
        <div className="mt-3 overflow-hidden rounded-xl border border-indigo-200 bg-white dark:border-indigo-900 dark:bg-gray-900">
            <div className="flex items-start justify-between gap-2 border-b border-indigo-100 bg-indigo-50/70 px-3 py-2 dark:border-indigo-900 dark:bg-indigo-950/40">
                <div className="min-w-0">
                    <p className="text-[11px] font-semibold uppercase tracking-wide text-indigo-600 dark:text-indigo-300">Plano da tela</p>
                    <p className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{plan.title}</p>
                    {plan.summary && <p className="mt-0.5 text-xs text-gray-600 dark:text-gray-300">{plan.summary}</p>}
                </div>
                {onShowPreview && (
                    <button
                        type="button"
                        onClick={onShowPreview}
                        className="shrink-0 rounded-md px-2 py-1 text-xs font-medium text-indigo-700 hover:bg-indigo-100 dark:text-indigo-300 dark:hover:bg-indigo-900/50"
                    >
                        <Icon name="eye" className="mr-1" />
                        Prévia
                    </button>
                )}
            </div>
            <ol className="divide-y divide-gray-100 dark:divide-gray-800">
                {(plan.sections ?? []).map((section, index) => {
                    const meta = SECTION_META[section.type] ?? SECTION_META.text;

                    return (
                        <li key={`${section.type}-${index}`} className="flex gap-2.5 px-3 py-2">
                            <span className="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-md bg-gray-100 text-[11px] text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                <Icon name={meta.icon} />
                            </span>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-semibold text-gray-800 dark:text-gray-100">
                                    {section.title}
                                    <span className="ml-1.5 font-normal text-gray-400">{meta.label}</span>
                                </p>
                                {section.description && <p className="text-xs text-gray-500 dark:text-gray-400">{section.description}</p>}
                                {section.items?.length > 0 && (
                                    <div className="mt-1 flex flex-wrap gap-1">
                                        {section.items.map((item) => (
                                            <span key={item} className="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] text-gray-700 dark:bg-gray-800 dark:text-gray-300">
                                                {item}
                                            </span>
                                        ))}
                                    </div>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
            {(plan.data_sources?.length > 0 || plan.questions?.length > 0) && (
                <div className="space-y-1 border-t border-gray-100 px-3 py-2 text-xs text-gray-600 dark:border-gray-800 dark:text-gray-300">
                    {plan.data_sources?.length > 0 && (
                        <p><span className="font-medium">Dados:</span> {plan.data_sources.join(' · ')}</p>
                    )}
                    {plan.questions?.map((question) => (
                        <p key={question} className="text-amber-700 dark:text-amber-300">
                            <Icon name="circle-question" className="mr-1" />
                            {question}
                        </p>
                    ))}
                </div>
            )}
        </div>
    );
}
