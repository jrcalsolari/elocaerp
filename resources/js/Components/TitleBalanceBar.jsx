import { formatMoney } from '@/utils/money';

export default function TitleBalanceBar({ amount, paidAmount, className = '' }) {
    const total = Number(amount) || 0;
    const paid = Number(paidAmount) || 0;
    const remaining = Math.max(0, total - paid);
    const percent = total > 0 ? Math.min(100, Math.round((paid / total) * 100)) : 0;

    let bar = 'bg-indigo-500';
    let hint = `Saldo ${formatMoney(remaining)}`;

    if (percent >= 100) {
        bar = 'bg-emerald-500';
        hint = 'Quitado';
    } else if (paid > 0) {
        bar = 'bg-sky-500';
    }

    return (
        <div className={`min-w-[7.5rem] ${className}`.trim()}>
            <p className="font-medium tabular-nums text-gray-900 dark:text-gray-100">{formatMoney(total)}</p>
            <div
                className="mt-1 h-1.5 overflow-hidden rounded-full bg-gray-300/90 dark:bg-gray-600"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={percent}
                aria-label={`Pago ${percent} por cento`}
                title={`${percent}% pago · ${hint}`}
            >
                <div className={`h-full rounded-full transition-all ${bar}`} style={{ width: `${percent}%` }} />
            </div>
            <p className="mt-0.5 text-[11px] text-gray-500 dark:text-gray-400">{hint}</p>
        </div>
    );
}
