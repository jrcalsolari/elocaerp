import Icon from '@/Components/Icon';
import { formatMoney } from '@/utils/money';

const metricLabels = {
    partners_count: 'Parceiros',
    products_count: 'Produtos',
    titles_count: 'Títulos financeiros',
    titles_sum: 'Valor total dos títulos',
    paid_sum: 'Valor pago',
    rentals_count: 'Locações',
    proposals_count: 'Propostas',
    quotations_count: 'Orçamentos',
    sales_count: 'Vendas',
    sales_total: 'Total vendido',
    commitments_count: 'Ordens de serviço',
    active_commitments: 'OS ativas',
    stock_balances_count: 'Saldos de estoque',
    assets_count: 'Bens seriados',
    fiscal_documents_count: 'Documentos fiscais',
    activity_count: 'Eventos de log',
    tickets_count: 'Chamados',
    open_tickets: 'Chamados abertos',
};

const metricMeta = {
    partners_count: { icon: 'users', tone: 'blue' },
    products_count: { icon: 'box', tone: 'sky' },
    titles_count: { icon: 'file-invoice-dollar', tone: 'indigo' },
    titles_sum: { icon: 'coins', tone: 'amber' },
    paid_sum: { icon: 'hand-holding-dollar', tone: 'emerald' },
    rentals_count: { icon: 'file-signature', tone: 'indigo' },
    proposals_count: { icon: 'file-lines', tone: 'sky' },
    quotations_count: { icon: 'file-invoice', tone: 'blue' },
    sales_count: { icon: 'cart-shopping', tone: 'indigo' },
    sales_total: { icon: 'sack-dollar', tone: 'emerald' },
    commitments_count: { icon: 'wrench', tone: 'amber' },
    active_commitments: { icon: 'circle-check', tone: 'emerald' },
    stock_balances_count: { icon: 'warehouse', tone: 'sky' },
    assets_count: { icon: 'barcode', tone: 'blue' },
    fiscal_documents_count: { icon: 'file-lines', tone: 'indigo' },
    activity_count: { icon: 'list-check', tone: 'slate' },
    tickets_count: { icon: 'headset', tone: 'indigo' },
    open_tickets: { icon: 'bell', tone: 'rose' },
};

const toneClasses = {
    blue: 'bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-300',
    sky: 'bg-sky-100 text-sky-600 dark:bg-sky-950 dark:text-sky-300',
    indigo: 'bg-indigo-100 text-indigo-600 dark:bg-indigo-950 dark:text-indigo-300',
    amber: 'bg-amber-100 text-amber-600 dark:bg-amber-950 dark:text-amber-300',
    emerald: 'bg-emerald-100 text-emerald-600 dark:bg-emerald-950 dark:text-emerald-300',
    rose: 'bg-rose-100 text-rose-500 dark:bg-rose-950 dark:text-rose-300',
    slate: 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
};

function formatValue(key, value) {
    if (key.endsWith('_sum') || key.endsWith('_total') || key === 'paid_sum') {
        return formatMoney(value);
    }

    return Number(value).toLocaleString('pt-BR');
}

export default function ReportHubSummaryCards({ metrics = {} }) {
    const periodLabel = metrics?.period_label ?? null;
    const summaryCards = Object.entries(metrics ?? {}).filter(([key]) => key !== 'period_label');

    if (summaryCards.length === 0) {
        return null;
    }

    return (
        <div className="space-y-2">
            {periodLabel ? (
                <p className="text-xs text-slate-500 dark:text-slate-400">{periodLabel}</p>
            ) : null}
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {summaryCards.map(([key, value]) => {
                    const meta = metricMeta[key] ?? { icon: 'chart-pie', tone: 'slate' };
                    const tone = toneClasses[meta.tone] ?? toneClasses.slate;

                    return (
                        <div
                            key={key}
                            className="flex items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm shadow-slate-200/60 dark:border-slate-800 dark:bg-slate-900 dark:shadow-none"
                        >
                            <div className="min-w-0">
                                <p className="text-sm font-medium text-slate-500 dark:text-slate-400">
                                    {metricLabels[key] ?? key}
                                </p>
                                <p className="mt-1 text-xl font-semibold tabular-nums text-slate-900 dark:text-white">
                                    {formatValue(key, value)}
                                </p>
                            </div>
                            <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full ${tone}`}>
                                <Icon name={meta.icon} className="text-sm" />
                            </span>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
