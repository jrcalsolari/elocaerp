import FormField from '@/Components/Form/FormField';
import PrimaryButton from '@/Components/PrimaryButton';
import StatusBadge from '@/Components/StatusBadge';
import TextInput from '@/Components/TextInput';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';
import { useState } from 'react';

function toDatetimeLocalValue(iso) {
    if (!iso) {
        return '';
    }
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
        return '';
    }
    const pad = (n) => String(n).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

export default function FieldDispatchVisitCard({ visit, statusEntity }) {
    const [scheduledAt, setScheduledAt] = useState(() => toDatetimeLocalValue(visit.scheduled_at));
    const [processing, setProcessing] = useState(false);

    const saveSchedule = () => {
        if (!scheduledAt) {
            return;
        }
        setProcessing(true);
        router.patch(route('field.visits.schedule', visit.id), { scheduled_at: scheduledAt }, {
            preserveScroll: true,
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <article className="rounded-xl border border-gray-200/80 bg-white/80 p-3 shadow-sm dark:border-gray-700/80 dark:bg-gray-900/60">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <p className="font-semibold text-gray-900 dark:text-gray-100">
                        O.S. {visit.service_order_number ?? '—'}
                        <span className="ml-2 text-sm font-normal text-gray-500">Visita #{visit.sequence ?? '—'}</span>
                    </p>
                    <p className="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                        {visit.technician_name ?? 'Sem responsável'} · {formatDateTime(visit.scheduled_at)}
                    </p>
                </div>
                <StatusBadge value={visit.status} entityType={statusEntity} />
            </div>
            <div className="mt-3 grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
                <FormField label="Reagendar" htmlFor={`schedule-${visit.id}`}>
                    <TextInput
                        id={`schedule-${visit.id}`}
                        type="datetime-local"
                        className="block w-full"
                        value={scheduledAt}
                        onChange={(e) => setScheduledAt(e.target.value)}
                    />
                </FormField>
                <PrimaryButton type="button" className="sm:mb-0.5" disabled={processing || !scheduledAt} onClick={saveSchedule}>
                    Salvar horário
                </PrimaryButton>
            </div>
        </article>
    );
}
