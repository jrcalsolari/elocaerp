import { formatMoney } from '@/utils/money';

const numberFormat = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 2 });
const integerFormat = new Intl.NumberFormat('pt-BR', { maximumFractionDigits: 0 });

/** Formata um valor numérico conforme o formato declarado no bloco. */
export function formatBlockValue(value, format = 'number') {
    if (value === null || value === undefined || value === '' || Number.isNaN(Number(value))) {
        return '—';
    }

    const numeric = Number(value);

    switch (format) {
        case 'currency':
            return formatMoney(numeric);
        case 'percent':
            return `${numberFormat.format(numeric)}%`;
        case 'integer':
            return integerFormat.format(numeric);
        default:
            return numberFormat.format(numeric);
    }
}

export const SEVERITY_META = {
    critical: { label: 'Crítico', className: 'bg-red-100 text-red-800 ring-red-200 dark:bg-red-950/60 dark:text-red-200 dark:ring-red-900', bar: 'bg-red-500' },
    high: { label: 'Alto', className: 'bg-orange-100 text-orange-800 ring-orange-200 dark:bg-orange-950/60 dark:text-orange-200 dark:ring-orange-900', bar: 'bg-orange-500' },
    medium: { label: 'Médio', className: 'bg-amber-100 text-amber-800 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-900', bar: 'bg-amber-400' },
    low: { label: 'Baixo', className: 'bg-sky-100 text-sky-800 ring-sky-200 dark:bg-sky-950/60 dark:text-sky-200 dark:ring-sky-900', bar: 'bg-sky-400' },
    info: { label: 'Informativo', className: 'bg-gray-100 text-gray-700 ring-gray-200 dark:bg-gray-800 dark:text-gray-200 dark:ring-gray-700', bar: 'bg-gray-400' },
};

export const CATEGORY_LABELS = {
    financial_risk: 'Risco financeiro',
    operational_risk: 'Risco operacional',
    inconsistency: 'Inconsistência',
    incomplete_process: 'Processo incompleto',
    commercial_opportunity: 'Oportunidade comercial',
    financial_loss: 'Perda financeira',
    dependency: 'Dependência entre módulos',
    anomaly: 'Fora do esperado',
};

export const AMOUNT_CLASS_META = {
    confirmed: { label: 'Valores confirmados', hint: 'Devidos e já vencidos', className: 'text-emerald-700 dark:text-emerald-300' },
    recoverable: { label: 'Receita recuperável', hint: 'Usada e ainda não cobrada', className: 'text-indigo-700 dark:text-indigo-300' },
    saving: { label: 'Economia potencial', hint: 'Possível, a confirmar', className: 'text-teal-700 dark:text-teal-300' },
    estimate: { label: 'Estimativas', hint: 'Calculadas com premissas', className: 'text-amber-700 dark:text-amber-300' },
    commercial_opportunity: { label: 'Oportunidades comerciais', hint: 'Potencial de venda, não garantido', className: 'text-violet-700 dark:text-violet-300' },
};
