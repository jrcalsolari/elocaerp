import { useState } from 'react';
import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { displayStatus } from '@/Pages/Financial/Titles/Partials/FinancialTitleShowPanel';
import { financialTitleStatusLabels, financialTitleStatusTones } from '@/config/constants';
import { formatDate, isCalendarDateBefore, parseCalendarDate, startOfCalendarDay } from '@/utils/datetime';
import { digitsOnly, formatDocument } from '@/utils/formErrors';
import { commercialOriginLabel, financialTitleDescriptor } from '@/utils/financialTitleDisplay';
import { relation } from '@/utils/model';
import { formatMoney } from '@/utils/money';


const agingBuckets = [
    { key: '1_30', label: '1 a 30', value: 'text-blue-700 dark:text-blue-300' },
    { key: '31_60', label: '31 a 60', value: 'text-amber-700 dark:text-amber-300' },
    { key: '61_90', label: '61 a 90', value: 'text-orange-700 dark:text-orange-300' },
    { key: '90_plus', label: '+ 90', value: 'text-rose-700 dark:text-rose-300' },
];

function calendarDayDiff(value) {
    const date = startOfCalendarDay(parseCalendarDate(value));
    const today = startOfCalendarDay(new Date());

    if (!date || !today) {
        return null;
    }

    return Math.round((date.getTime() - today.getTime()) / 86_400_000);
}

function initials(name) {
    const parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
    const letters = `${parts[0]?.[0] ?? ''}${parts[1]?.[0] ?? ''}`;

    return letters.toUpperCase() || 'CL';
}

function partnerDocument(partner) {
    const digits = digitsOnly(partner?.document ?? '');

    if (!digits) {
        return null;
    }

    return formatDocument(digits, digits.length > 11 ? 'pj' : 'pf');
}

function canSettle(row, statusCatalog) {
    const keys = statusCatalog?.openForSettlementKeys ?? ['open', 'partial'];

    return keys.includes(row?.status) && Number(row?.paid_amount ?? 0) < Number(row?.amount ?? 0);
}

function buildAlerts(row, payable) {
    const alerts = [];
    const status = displayStatus(row);
    const days = calendarDayDiff(row?.due_date);
    const paid = Number(row?.paid_amount ?? 0);

    if (status === 'overdue' && days != null && days < 0) {
        const overdue = Math.abs(days);
        alerts.push(overdue === 1 ? 'Título vencido há 1 dia' : `Título vencido há ${overdue} dias`);
    }

    if ((status === 'overdue' || row?.status === 'open' || row?.status === 'partial') && paid <= 0 && isCalendarDateBefore(row?.due_date)) {
        alerts.push('Ainda não houve pagamento');
    }

    if (row?.status === 'partial') {
        alerts.push(payable ? 'Pagamento parcial em aberto' : 'Recebimento parcial em aberto');
    }

    return alerts;
}

function Field({ icon, label, children, emphasize = false }) {
    return (
        <div className="min-w-0">
            <p className="flex items-center gap-1.5 text-[11px] text-slate-400">
                <Icon name={icon} className="text-[10px]" />
                {label}
            </p>
            <p className={`mt-0.5 truncate text-sm ${emphasize ? 'font-semibold text-rose-600 dark:text-rose-400' : 'font-medium text-slate-800 dark:text-slate-100'}`}>
                {children}
            </p>
        </div>
    );
}

export default function ReceivableTitleInspector({
    title,
    direction = 'receivable',
    statusCatalog = null,
    partnerAging = {},
    onShow,
    onSettle,
    onPrintInvoice,
    onPrintReceipt,
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const [copied, setCopied] = useState(false);
    const slipStatusCatalog = useStatusCatalog('bank_slip');
    const partner = relation(title, 'partner');
    const document = relation(title, 'commercialDocument');
    const paymentMethod = relation(title, 'paymentMethod');
    const payable = direction === 'payable';
    const slip = payable ? null : relation(title, 'currentSlip');
    const amount = Number(title?.amount ?? 0);
    const paid = Number(title?.paid_amount ?? 0);
    const balance = Math.max(0, amount - paid);
    const status = displayStatus(title);
    const overdue = status === 'overdue';
    const documentLabel = partnerDocument(partner);
    const aging = partner?.id ? partnerAging?.[partner.id] : null;
    const alerts = buildAlerts(title, payable);
    const settleable = canSettle(title, statusCatalog);
    const labels = statusCatalog?.labels ?? financialTitleStatusLabels;
    const tones = statusCatalog?.tones ?? financialTitleStatusTones;
    const slipLine = slip?.digitable_line || slip?.barcode || '';

    const copyLine = async () => {
        if (!slipLine || !navigator.clipboard?.writeText) {
            return;
        }

        try {
            await navigator.clipboard.writeText(slipLine);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 1600);
        } catch {
            setCopied(false);
        }
    };

    const printSlip = () => {
        openPrintPreview(
            absoluteRoute('financial.boletos.index', { ids: title.id, print: 1 }),
            'Boleto',
        );
    };

    return (
        <aside className="w-full shrink-0 rounded-2xl border border-slate-200/80 bg-white shadow-sm shadow-slate-200/60 xl:sticky xl:top-4 xl:max-h-[calc(100vh-7rem)] xl:overflow-y-auto dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <div className="border-b border-slate-100 p-4 dark:border-slate-800">
                <div className="flex items-start gap-3">
                    <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-indigo-100 text-xs font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-200">
                        {initials(partner?.name)}
                    </span>
                    <div className="min-w-0 flex-1">
                        <div className="flex items-start justify-between gap-2">
                            <h2 className="truncate text-sm font-semibold text-slate-900 dark:text-white">
                                {partner?.name ?? (payable ? 'Sem fornecedor' : 'Sem cliente')}
                            </h2>
                            <StatusBadge
                                entityType="financial_title"
                                value={status}
                                labels={labels}
                                tones={tones}
                            />
                        </div>
                        {documentLabel && (
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{documentLabel}</p>
                        )}
                    </div>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-3">
                    <Field icon="file-lines" label="Documento">{financialTitleDescriptor(title)}</Field>
                    <Field icon="file-contract" label="Origem">{commercialOriginLabel(document) ?? 'Lançamento manual'}</Field>
                    <Field icon="calendar" label="Emissão">{formatDate(title?.issue_date)}</Field>
                    <Field icon="calendar-day" label="Vencimento" emphasize={overdue}>
                        {formatDate(title?.due_date)}
                        {overdue ? ' (vencido)' : ''}
                    </Field>
                    <Field icon="dollar-sign" label="Valor original">{formatMoney(amount)}</Field>
                    <Field icon="circle-check" label={payable ? 'Valor pago' : 'Valor recebido'}>{formatMoney(paid)}</Field>
                    <Field icon="scale-unbalanced" label={payable ? 'Saldo a pagar' : 'Saldo a receber'} emphasize={balance > 0}>{formatMoney(balance)}</Field>
                    <Field icon="money-check-dollar" label="Forma de pagamento">{paymentMethod?.name ?? '—'}</Field>
                </div>

                <div className="mt-4 flex flex-wrap gap-2">
                    {settleable && (
                        <PrimaryButton type="button" icon="check" onClick={() => onSettle?.(title)}>
                            Baixar título
                        </PrimaryButton>
                    )}
                    <SecondaryButton type="button" onClick={() => onShow?.(title)}>
                        <Icon name="eye" className="mr-1.5" />
                        Ver ficha
                    </SecondaryButton>
                    {document && (
                        <SecondaryButton type="button" onClick={() => onPrintInvoice?.(title)}>
                            <Icon name="file-lines" className="mr-1.5" />
                            Imprimir fatura
                        </SecondaryButton>
                    )}
                    {paid > 0 && (
                        <SecondaryButton type="button" onClick={() => onPrintReceipt?.(title)}>
                            <Icon name="receipt" className="mr-1.5" />
                            Imprimir recibo
                        </SecondaryButton>
                    )}
                </div>
            </div>

            {slip && (
                <div className="border-b border-slate-100 p-4 dark:border-slate-800">
                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Informações de cobrança</h3>
                    <div className="mt-3 rounded-xl border border-slate-200 p-3 dark:border-slate-700">
                        <div className="flex items-center gap-2 text-sm font-medium text-slate-800 dark:text-slate-100">
                            <Icon name="barcode" />
                            Boleto bancário
                            <span className="ml-auto text-xs font-normal text-slate-400">
                                {slipStatusCatalog.labels?.[slip.status] ?? slip.status ?? ''}
                            </span>
                        </div>
                        {slipLine && (
                            <p className="mt-2 break-all font-mono text-[11px] leading-relaxed text-slate-500 dark:text-slate-400">
                                {slipLine}
                            </p>
                        )}
                        <div className="mt-3 grid grid-cols-2 gap-2 text-xs">
                            <div>
                                <p className="text-slate-400">Vencimento</p>
                                <p className="font-medium text-slate-700 dark:text-slate-200">{formatDate(title?.due_date)}</p>
                            </div>
                            <div>
                                <p className="text-slate-400">Valor</p>
                                <p className="font-medium text-slate-700 dark:text-slate-200">{formatMoney(balance > 0 ? balance : amount)}</p>
                            </div>
                        </div>
                        <div className="mt-3 flex flex-wrap gap-2">
                            {slipLine && (
                                <SecondaryButton type="button" onClick={copyLine}>
                                    {copied ? 'Copiado' : 'Copiar código'}
                                </SecondaryButton>
                            )}
                            <SecondaryButton type="button" onClick={printSlip}>
                                Gerar 2ª via
                            </SecondaryButton>
                        </div>
                    </div>
                </div>
            )}

            {partner?.id && (
                <div className="border-b border-slate-100 p-4 dark:border-slate-800">
                    <h3 className="text-sm font-semibold text-slate-900 dark:text-white">Resumo de aging (dias em atraso)</h3>
                    <div className="mt-3 grid grid-cols-4 gap-2">
                        {agingBuckets.map((bucket) => {
                            const data = aging?.[bucket.key] ?? { count: 0, total: 0 };
                            const count = Number(data.count ?? 0);

                            return (
                                <div key={bucket.key} className="min-w-0">
                                    <p className="text-[11px] text-slate-400">{bucket.label}</p>
                                    <p className={`mt-1 text-xs font-semibold tabular-nums ${bucket.value}`}>{formatMoney(data.total)}</p>
                                    <p className="text-[10px] text-slate-400">
                                        {count}
                                        {' '}
                                        {count === 1 ? 'título' : 'títulos'}
                                    </p>
                                </div>
                            );
                        })}
                    </div>
                </div>
            )}

            {alerts.length > 0 && (
                <div className="p-4">
                    <h3 className="flex items-center gap-2 text-sm font-semibold text-rose-700 dark:text-rose-300">
                        <Icon name="bell" />
                        {payable ? 'Alertas de vencimento' : 'Alertas de cobrança'}
                    </h3>
                    <ul className="mt-3 space-y-1.5 rounded-xl bg-rose-50 px-3 py-2.5 text-xs text-rose-800 dark:bg-rose-950/40 dark:text-rose-200">
                        {alerts.map((alert) => (
                            <li key={alert} className="flex gap-2">
                                <span aria-hidden className="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-rose-500" />
                                <span>{alert}</span>
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </aside>
    );
}
