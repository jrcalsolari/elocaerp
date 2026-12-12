import FieldVisitsViewAssistant from '@/Components/Ai/FieldVisitsViewAssistant';
import AppShell from '@/Layouts/AppShell';
import FieldDispatchTimeline from '@/Pages/Field/Dispatch/Partials/FieldDispatchTimeline';
import FieldDispatchToolbar from '@/Pages/Field/Dispatch/FieldDispatchToolbar';
import FieldDispatchViewTabs from '@/Pages/Field/Dispatch/FieldDispatchViewTabs';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Timeline({ visits, technicians, filters, statusEntity }) {
    const [processing, setProcessing] = useState(false);

    useTenantChannel('field.dispatch', '.field.visit.updated', () => {
        router.reload({ only: ['visits', 'filters'], preserveScroll: true });
    });

    return (
        <AppShell header="Despacho de campo">
            <Head title="Linha do tempo" />
            <div className="space-y-4 p-4">
                <FieldDispatchViewTabs filters={filters} />
                <FieldDispatchToolbar
                    filters={filters}
                    technicians={technicians}
                    reloadOnly={['visits', 'technicians', 'filters']}
                    onLoadingChange={setProcessing}
                />
                <div className={processing ? 'opacity-60 transition-opacity' : ''}>
                    <FieldDispatchTimeline
                        visits={visits}
                        technicians={technicians}
                        filters={filters}
                        statusEntity={statusEntity}
                    />
                </div>
            </div>
            <FieldVisitsViewAssistant route="field.dispatch.timeline" reloadOnly={['visits', 'technicians', 'filters']} />
        </AppShell>
    );
}
