import Icon from '@/Components/Icon';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import { memo } from 'react';
import { formatDateTime, parseCalendarDate, startOfCalendarDay } from '@/utils/datetime';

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

function scheduleDayDiff(scheduledAt) {
    const date = startOfCalendarDay(parseCalendarDate(scheduledAt));
    const today = startOfCalendarDay(new Date());

    if (!date || !today) {
        return null;
    }

    return Math.round((date.getTime() - today.getTime()) / 86_400_000);
}

function buildAlerts(visit) {
    const alerts = [];
    const days = scheduleDayDiff(visit?.scheduled_at);

    if (days != null && days < 0) {
        const overdue = Math.abs(days);
        alerts.push(overdue === 1 ? 'Agendamento atrasado há 1 dia' : `Agendamento atrasado há ${overdue} dias`);
    }

    const now = Date.now();
    const dispatchDue = visit?.sla_dispatch_due_at ? Date.parse(visit.sla_dispatch_due_at) : null;
    const onSiteDue = visit?.sla_on_site_due_at ? Date.parse(visit.sla_on_site_due_at) : null;

    if (dispatchDue && dispatchDue <= now + 4 * 3_600_000) {
        alerts.push('SLA de despacho próximo ou vencido');
    }

    if (onSiteDue && onSiteDue <= now + 4 * 3_600_000) {
        alerts.push('SLA no local próximo ou vencido');
    }

    if (visit?.status === 'impeded') {
        alerts.push('Visita marcada como impedida');
    }

    return alerts;
}

function FieldVisitInspector({ visit, statusEntity, onShow }) {
    if (!visit) {
        return (
            <aside className="w-full shrink-0 rounded-2xl border border-dashed border-slate-200 bg-slate-50/80 p-6 text-center text-sm text-slate-500 dark:border-slate-800 dark:bg-slate-900/40 dark:text-slate-400 xl:sticky xl:top-4">
                Selecione uma visita na lista para ver o resumo.
            </aside>
        );
    }

    const alerts = buildAlerts(visit);
    const days = scheduleDayDiff(visit.scheduled_at);
    const overdue = days != null && days < 0;
    const activity = visit.activity_type;

    return (
        <aside className="w-full shrink-0 rounded-2xl border border-slate-200/80 bg-white shadow-sm shadow-slate-200/60 xl:sticky xl:top-4 xl:max-h-[calc(100vh-7rem)] xl:overflow-y-auto dark:border-slate-800 dark:bg-slate-900 dark:shadow-none">
            <div className="border-b border-slate-100 p-4 dark:border-slate-800">
                <div className="flex items-start gap-3">
                    <span
                        className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-sm font-semibold text-white"
                        style={{ backgroundColor: activity?.color ?? '#6366f1' }}
                    >
                        #{visit.sequence}
                    </span>
                    <div className="min-w-0 flex-1">
                        <div className="flex items-start justify-between gap-2">
                            <h2 className="truncate text-sm font-semibold text-slate-900 dark:text-white">
                                O.S. {visit.service_order?.number ?? '—'}
                                {' · '}
                                Visita #{visit.sequence}
                            </h2>
                            <StatusBadge value={visit.status} entityType={statusEntity} />
                        </div>
                        {activity?.name && (
                            <p className="mt-0.5 text-xs text-slate-500 dark:text-slate-400">{activity.name}</p>
                        )}
                    </div>
                </div>

                <div className="mt-4 grid grid-cols-2 gap-x-3 gap-y-3">
                    <Field icon="calendar-day" label="Agendamento" emphasize={overdue}>
                        {formatDateTime(visit.scheduled_at)}
                        {overdue ? ' (atrasada)' : ''}
                    </Field>
                    <Field icon="user" label="Responsável">{visit.technician_name ?? '—'}</Field>
                    <Field icon="location-dot" label="Endereço" emphasize={false}>
                        {visit.address_label ?? '—'}
                    </Field>
                    <Field icon="gauge-high" label="SLA despacho">
                        {visit.sla_dispatch_due_at ? formatDateTime(visit.sla_dispatch_due_at) : '—'}
                    </Field>
                    <Field icon="gauge-high" label="SLA no local">
                        {visit.sla_on_site_due_at ? formatDateTime(visit.sla_on_site_due_at) : '—'}
                    </Field>
                </div>

                <div className="mt-4 flex flex-wrap gap-2">
                    <PrimaryButton type="button" icon="eye" onClick={() => onShow?.(visit)}>
                        Ver ficha
                    </PrimaryButton>
                </div>
            </div>

            {alerts.length > 0 && (
                <div className="p-4">
                    <h3 className="flex items-center gap-2 text-sm font-semibold text-rose-700 dark:text-rose-300">
                        <Icon name="bell" />
                        Alertas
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

export default memo(FieldVisitInspector);
