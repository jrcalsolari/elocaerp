import { formatQty } from '@/utils/quantity';

const toneText = {
    available: 'text-green-700 dark:text-green-300',
    partial: 'text-sky-700 dark:text-sky-300',
    projected: 'text-amber-800 dark:text-amber-300',
    unavailable: 'text-red-700 dark:text-red-300',
    at_risk: 'text-rose-700 dark:text-rose-300',
    untracked: 'text-gray-500 dark:text-gray-400',
};

export function cellTitle(cell) {
    if (!cell?.tracks_stock) {
        return 'Sem controle de estoque — saldo fictício não é exibido';
    }

    // RN-DSP-02: confirmado, projetado e em risco nunca somados num número só.
    const parts = [
        `Disponível (confirmado) ${formatQty(cell.available)}`,
        `Estoque ${formatQty(cell.stock)}`,
        `Confirmado ${formatQty(cell.confirmed)}`,
    ];

    if (cell.projected > 0) {
        parts.push(`Projetado ${formatQty(cell.projected)} (sobra ${formatQty(cell.available_projected)} se confirmar)`);
    }

    if (cell.at_risk > 0) {
        parts.push(`Em risco ${formatQty(cell.at_risk)} (retorno atrasado; sobra ${formatQty(cell.available_worst)} se não voltar)`);
    }

    return parts.join(' · ');
}

function QtyRow({ label, value, tone = 'text-gray-600 dark:text-gray-300', emphasize = false }) {
    return (
        <div className={`flex items-baseline justify-between gap-2 tabular-nums ${emphasize ? 'text-sm font-semibold' : 'text-[11px]'}`}>
            <span className={emphasize ? 'text-[11px] font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400' : 'text-gray-500 dark:text-gray-400'}>
                {label}
            </span>
            <span className={tone}>{value}</span>
        </div>
    );
}

export default function AvailabilityDayCell({ cell, compact = false }) {
    if (!cell) {
        return '—';
    }

    if (!cell.tracks_stock) {
        return (
            <div className={compact ? '' : 'min-w-[8rem]'} title={cellTitle(cell)}>
                <p className="text-[11px] text-gray-500 dark:text-gray-400">Sem controle</p>
            </div>
        );
    }

    const availableTone = toneText[cell.tone] ?? toneText.available;

    return (
        <div className={compact ? 'space-y-0.5' : 'min-w-[8.5rem] space-y-0.5'} title={cellTitle(cell)}>
            <QtyRow
                label={compact ? 'Disp.' : 'Disponível'}
                value={formatQty(cell.available)}
                tone={availableTone}
                emphasize
            />
            <QtyRow label={compact ? 'Est.' : 'Estoque'} value={formatQty(cell.stock)} />
            <QtyRow label={compact ? 'Conf.' : 'Confirmado'} value={formatQty(cell.confirmed)} />
            {cell.projected > 0 && (
                <QtyRow
                    label={compact ? 'Proj.' : 'Projetado'}
                    value={`${formatQty(cell.projected)} → ${formatQty(cell.available_projected)}`}
                    tone="text-amber-700 dark:text-amber-300"
                />
            )}
            {cell.at_risk > 0 && (
                <QtyRow
                    label={compact ? 'Risco' : 'Em risco'}
                    value={`${formatQty(cell.at_risk)} → ${formatQty(cell.available_worst)}`}
                    tone="text-rose-700 dark:text-rose-300"
                />
            )}
        </div>
    );
}
