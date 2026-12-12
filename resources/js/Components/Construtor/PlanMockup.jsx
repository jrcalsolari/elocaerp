import { Chart } from '@/Components/Chart';
import CompactFormModal from '@/Components/CompactFormModal';
import DataTable from '@/Components/DataTable';
import FormField from '@/Components/Form/FormField';
import Metric from '@/Components/Metric';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { useMemo, useState } from 'react';

const SAMPLE_VALUES = [128450, 86320, 42130, 17, 9800, 315];
const MONEY_HINT = /(valor|total|saldo|receb|pag|fatur|receita|despesa|custo|ticket|entrada|sa[ií]da|caixa|r\$)/i;

function sampleSeries(seed, count = 5) {
    const labels = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago'];

    return labels.slice(0, count).map((label, index) => ({
        label,
        value: 20 + ((seed.length * 17 + index * 23) % 80),
    }));
}

function inputTypeFor(label) {
    const normalized = label.toLowerCase();

    if (/(data|vencimento|emiss|compet|prazo|in[ií]cio|fim)/.test(normalized)) {
        return 'date';
    }

    if (/(valor|pre[cç]o|total|quantidade|qtd)/.test(normalized)) {
        return 'number';
    }

    return 'text';
}

function MockForm({ section }) {
    const fields = section.items?.length ? section.items : ['Campo'];

    return (
        <div className="grid gap-4 sm:grid-cols-2">
            {fields.map((field) => (
                <TextInput key={field} label={field} type={inputTypeFor(field)} placeholder={field} readOnly />
            ))}
        </div>
    );
}

function Section({ section, onOpenForm, planTitle }) {
    const items = section.items ?? [];

    switch (section.type) {
        case 'header': {
            const actions = items
                .map((item) => item.replace(/^(bot[aã]o|a[cç][aã]o)\s*:?\s*/i, '').trim())
                .filter((item) => item && item !== planTitle);

            return (
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-2xl font-semibold text-gray-900 dark:text-gray-100">{planTitle || section.title}</h2>
                        {section.description && <p className="text-sm text-gray-500">{section.description}</p>}
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {actions.map((item, index) => (index === actions.length - 1
                            ? <PrimaryButton key={item} type="button">{item}</PrimaryButton>
                            : <SecondaryButton key={item} type="button">{item}</SecondaryButton>))}
                    </div>
                </div>
            );
        }
        case 'filters':
            return (
                <div className="flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    {(items.length ? items : ['Período']).map((item) => (
                        <div key={item} className="min-w-[160px] flex-1">
                            <FormField label={item} span={12}>
                                <TextInput placeholder="Todos" readOnly />
                            </FormField>
                        </div>
                    ))}
                </div>
            );
        case 'kpis':
            return (
                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {(items.length ? items : [section.title]).map((item, index) => (
                        <Metric key={item} label={item} value={SAMPLE_VALUES[index % SAMPLE_VALUES.length]} format={MONEY_HINT.test(item) ? 'currency' : 'number'} />
                    ))}
                </div>
            );
        case 'chart': {
            const months = sampleSeries(section.title, 6).map((point) => point.label);
            const multi = items.length > 1 && section.chart_type !== 'pie';

            return (
                <Chart
                    chartType={section.chart_type ?? 'bar'}
                    title={section.title}
                    format={MONEY_HINT.test(`${section.title} ${items.join(' ')}`) ? 'currency' : 'number'}
                    categories={multi ? months : null}
                    series={multi
                        ? items.map((label, index) => ({ label, data: sampleSeries(label + index, 6).map((point) => point.value * 1000) }))
                        : (section.chart_type === 'pie' && items.length > 1
                            ? items.map((label, index) => ({ label, value: 30 + index * 15 }))
                            : sampleSeries(section.title))}
                />
            );
        }
        case 'table':
            return (
                <div className="space-y-2">
                    <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-200">{section.title}</h3>
                    <DataTable
                        columns={(items.length ? items : ['Nome']).map((label, index) => ({ key: `c${index}`, label }))}
                        paginator={{ data: [0, 1, 2].map((row) => Object.fromEntries([['id', row], ...(items.length ? items : ['Nome']).map((label, index) => [`c${index}`, `${label} ${row + 1}`])])) }}
                    />
                </div>
            );
        case 'form':
            return (
                <div className="flex items-center justify-between rounded-xl border border-dashed border-indigo-300 bg-indigo-50/50 p-4 dark:border-indigo-800 dark:bg-indigo-950/30">
                    <div>
                        <p className="text-sm font-semibold text-gray-900 dark:text-gray-100">{section.title}</p>
                        <p className="text-xs text-gray-500">{items.length} campo(s) · abre em modal</p>
                    </div>
                    <SecondaryButton type="button" onClick={() => onOpenForm(section)}>Ver formulário</SecondaryButton>
                </div>
            );
        case 'kanban':
            return (
                <div className="space-y-2">
                    <h3 className="text-sm font-semibold text-gray-800 dark:text-gray-200">{section.title}</h3>
                    <div className="flex gap-3 overflow-x-auto pb-2">
                        {(items.length ? items : ['A fazer', 'Fazendo', 'Feito']).map((column) => (
                            <div key={column} className="w-56 shrink-0 rounded-xl bg-gray-100 p-2 dark:bg-gray-800">
                                <p className="px-1 pb-2 text-xs font-semibold text-gray-600 dark:text-gray-300">{column}</p>
                                {[1, 2].map((card) => (
                                    <div key={card} className="mb-2 rounded-lg border border-gray-200 bg-white p-2 text-xs text-gray-500 dark:border-gray-700 dark:bg-gray-900">
                                        Cartão {card}
                                    </div>
                                ))}
                            </div>
                        ))}
                    </div>
                </div>
            );
        case 'actions':
            return (
                <div className="flex flex-wrap gap-2">
                    {items.map((item) => <PrimaryButton key={item} type="button">{item}</PrimaryButton>)}
                </div>
            );
        default:
            return (
                <div className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                    <p className="text-sm font-semibold text-gray-800 dark:text-gray-100">{section.title}</p>
                    {section.description && <p className="mt-1 text-sm text-gray-500">{section.description}</p>}
                    {items.length > 0 && <ul className="mt-2 list-disc pl-5 text-sm text-gray-600 dark:text-gray-300">{items.map((item) => <li key={item}>{item}</li>)}</ul>}
                </div>
            );
    }
}

/**
 * Prévia visual do plano com os componentes reais do kit e dados fictícios.
 * Mostra como a tela vai ficar antes de qualquer código ser gerado (sem custo de IA).
 */
export default function PlanMockup({ plan }) {
    const [formSection, setFormSection] = useState(null);
    const sections = useMemo(() => {
        const list = plan?.sections ?? [];

        return list.some((section) => section.type === 'header')
            ? list
            : [{ type: 'header', title: plan?.title ?? 'Nova tela', description: plan?.summary, items: [] }, ...list];
    }, [plan]);

    if (!plan) {
        return null;
    }

    return (
        <div className="relative space-y-6">
            <div className="sticky top-0 z-10 -mx-4 -mt-4 mb-2 flex items-center gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2 text-xs font-medium text-amber-800 dark:border-amber-900 dark:bg-amber-950/60 dark:text-amber-200">
                <i className="fa-solid fa-wand-magic-sparkles" aria-hidden />
                Prévia do plano · dados fictícios · nada foi construído ainda
            </div>
            {sections.map((section, index) => (
                <Section key={`${section.type}-${index}`} section={section} onOpenForm={setFormSection} planTitle={plan?.title} />
            ))}
            <CompactFormModal show={Boolean(formSection)} title={formSection?.title ?? ''} onClose={() => setFormSection(null)} zIndex={240}>
                {formSection && <MockForm section={formSection} />}
            </CompactFormModal>
        </div>
    );
}
