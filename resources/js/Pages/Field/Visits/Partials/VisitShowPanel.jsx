import StatusBadge, { useStatusCatalog } from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowTimeline,
    themeFromStatus,
} from '@/Components/RecordShow';
import { formatDateTime } from '@/utils/datetime';
import { router } from '@inertiajs/react';

export default function VisitShowPanel({ record, statusEntity, transitionStatuses = [], transitionLabels = {} }) {
    const statusCatalog = useStatusCatalog(statusEntity);

    if (!record) {
        return null;
    }

    const reload = () => router.reload({ only: ['modalProps'], preserveScroll: true });
    const statusLabel = (status) => (status ? (statusCatalog.labels?.[status] ?? status) : '—');
    const technician = record.technician_name ?? record.responsible_technician?.partner?.name;
    const events = record.status_events ?? [];

    const transition = (status) => {
        router.post(route('field.visits.transition', record.id), { status }, {
            preserveScroll: true,
            onSuccess: reload,
        });
    };

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(record.status)}
                eyebrow="Visita de campo"
                eyebrowIcon="location-dot"
                title={`Visita #${record.sequence}`}
                subtitle={record.service_order?.number ? `O.S. ${record.service_order.number}` : null}
                badge={<StatusBadge value={record.status} entityType={statusEntity} size="lg" />}
                facts={[
                    { label: 'Agendada', icon: 'calendar', value: formatDateTime(record.scheduled_at) },
                    { label: 'Responsável', icon: 'user-gear', value: technician ?? '—' },
                    { label: 'SLA despacho', icon: 'truck-fast', value: formatDateTime(record.sla_dispatch_due_at) },
                    { label: 'SLA no local', icon: 'stopwatch', value: formatDateTime(record.sla_on_site_due_at) },
                ]}
                actions={transitionStatuses.map((status, index) => ({
                    key: `transition-${status}`,
                    label: transitionLabels[status] ?? statusLabel(status),
                    icon: 'arrow-right-arrow-left',
                    variant: index === 0 ? 'primary' : undefined,
                    menu: index > 0,
                    section: 'Mudar situação',
                    onClick: () => transition(status),
                }))}
            />

            <ShowLayout
                aside={(
                    <ShowSection title="Local" icon="map-location-dot">
                        <ShowFieldGrid columns={1}>
                            <ShowDetailField label="Endereço" icon="location-dot" value={record.address_label} />
                            <ShowDetailField label="Responsável" icon="user-gear" value={technician} />
                        </ShowFieldGrid>
                    </ShowSection>
                )}
            >
                <ShowSection title="Histórico" icon="clock-rotate-left" count={events.length || null}>
                    {events.length > 0 ? (
                        <ShowTimeline
                            items={events.map((event) => ({
                                key: event.id,
                                icon: 'arrow-right-arrow-left',
                                tone: 'accent',
                                title: `${statusLabel(event.from_status)} → ${statusLabel(event.to_status)}`,
                                time: formatDateTime(event.created_at),
                            }))}
                        />
                    ) : (
                        <p className="text-sm text-gray-500 dark:text-gray-400">Nenhuma mudança de situação registrada.</p>
                    )}
                </ShowSection>
            </ShowLayout>
        </div>
    );
}
