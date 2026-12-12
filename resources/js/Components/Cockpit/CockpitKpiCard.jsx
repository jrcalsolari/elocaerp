import CockpitSparkline from '@/Components/Cockpit/CockpitSparkline';
import { resolveWidgetIcon, resolveWidgetSize, sizeSpans, toneStyles } from '@/config/cockpitTheme';
import { formatMoney } from '@/utils/money';
import { pluralizePt } from '@/utils/pluralizePt';

function formatValue(widget) {
    if (widget.format === 'money') {
        return formatMoney(widget.value ?? 0);
    }

    return Number(widget.value ?? 0).toLocaleString('pt-BR');
}

export default function CockpitKpiCard({ widget, onClick, fillCell = false }) {
    const tone = toneStyles[widget.tone] ?? toneStyles.gray;
    const size = resolveWidgetSize(widget);
    const icon = resolveWidgetIcon(widget);
    const clickable = Boolean(widget.drilldownScope && onClick);
    const isHero = size === 'hero';

    const className = [
        'group relative flex h-full min-h-[112px] flex-col overflow-hidden rounded-2xl border bg-white text-left shadow-md shadow-gray-200/60 ring-1 ring-gray-950/[0.04] transition duration-200',
        'dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:shadow-black/30 dark:ring-white/[0.06]',
        tone.border,
        !fillCell ? (sizeSpans[size] ?? sizeSpans.md) : 'min-w-0',
        clickable
            ? 'cursor-pointer hover:-translate-y-0.5 hover:shadow-lg hover:shadow-indigo-500/15 hover:ring-indigo-500/20'
            : 'cursor-default',
        isHero ? 'min-h-[128px] p-5' : 'p-4',
    ].join(' ');

    const content = (
        <>
            <span
                className={`absolute inset-x-0 top-0 h-1 bg-gradient-to-r ${tone.accentBar}`}
                aria-hidden
            />
            <span
                className={`pointer-events-none absolute inset-0 bg-gradient-to-br ${tone.surface} opacity-70 dark:hidden`}
                aria-hidden
            />
            <span
                className={`pointer-events-none absolute inset-x-0 top-1 h-16 bg-gradient-to-b ${tone.surface} opacity-30 dark:opacity-20`}
                aria-hidden
            />

            <div className="relative z-[1] flex flex-1 flex-col">
                <div className="flex items-start justify-between gap-3">
                    <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl shadow-sm ${tone.icon}`}>
                        <i className={`fa-solid fa-${icon} text-sm`} aria-hidden />
                    </span>
                    {widget.sparkline?.length > 1 && (
                        <CockpitSparkline
                            data={widget.sparkline}
                            color={tone.spark}
                            height={isHero ? 44 : 36}
                            className="w-[88px] shrink-0 opacity-90"
                        />
                    )}
                </div>

                <div className="mt-auto pt-3">
                    <p className="text-[11px] font-semibold text-gray-500 dark:text-gray-400">
                        {widget.label}
                    </p>
                    <p className={`mt-1 font-bold tabular-nums ${tone.value} ${isHero ? 'text-3xl' : 'text-2xl'}`}>
                        {formatValue(widget)}
                    </p>
                    <div className="mt-1.5 flex flex-wrap items-center gap-2">
                        {widget.count != null && (
                            <span className="whitespace-nowrap text-xs text-gray-500 dark:text-gray-400">
                                {pluralizePt(widget.count, 'registro')}
                            </span>
                        )}
                        {widget.delta != null && (
                            <span
                                className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                                    widget.delta >= 0
                                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200'
                                        : 'bg-red-100 text-red-800 dark:bg-red-950/70 dark:text-red-200'
                                }`}
                            >
                                {widget.delta >= 0 ? '+' : ''}
                                {Number(widget.delta).toFixed(1)}%
                                {widget.deltaLabel ? ` ${widget.deltaLabel}` : ''}
                            </span>
                        )}
                    </div>
                </div>

                {clickable && (
                    <p className="mt-2 text-xs font-medium text-indigo-600 opacity-0 transition group-hover:opacity-100 dark:text-indigo-300">
                        Ver listagem →
                    </p>
                )}
            </div>
        </>
    );

    if (!clickable) {
        return <div className={className}>{content}</div>;
    }

    return (
        <button type="button" className={className} onClick={(event) => onClick(widget, event)}>
            {content}
        </button>
    );
}
