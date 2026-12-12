import FieldVisitsViewAssistant from '@/Components/Ai/FieldVisitsViewAssistant';
import AppShell from '@/Layouts/AppShell';
import { toCalendarDateInput } from '@/utils/datetime';
import FieldDispatchMapPanel from '@/Pages/Field/Dispatch/Partials/FieldDispatchMapPanel';
import FieldDispatchToolbar from '@/Pages/Field/Dispatch/FieldDispatchToolbar';
import FieldDispatchViewTabs from '@/Pages/Field/Dispatch/FieldDispatchViewTabs';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import RouteOptimizerWizard from '@/Pages/Field/Dispatch/Partials/RouteOptimizerWizard';
import PrimaryButton from '@/Components/PrimaryButton';
import { Head, router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export default function Map({ visits, technicians, technicianLocations, filters, statusEntity }) {
    const [processing, setProcessing] = useState(false);
    const [wizardOpen, setWizardOpen] = useState(false);

    useTenantChannel('field.dispatch', '.field.visit.updated', () => {
        router.reload({ only: ['visits', 'filters', 'technicianLocations'], preserveScroll: true });
    });

    useEffect(() => {
        const timer = setInterval(() => {
            router.reload({ only: ['technicianLocations'], preserveScroll: true });
        }, 45_000);

        return () => clearInterval(timer);
    }, []);

    return (
        <AppShell header="Despacho de campo">
            <Head title="Mapa de campo" />
            <div className="space-y-4 p-4">
                <FieldDispatchViewTabs filters={filters} />
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <FieldDispatchToolbar
                        filters={filters}
                        technicians={technicians}
                        reloadOnly={['visits', 'filters', 'technicianLocations']}
                        onLoadingChange={setProcessing}
                    />
                    <PrimaryButton type="button" onClick={() => setWizardOpen(true)}>
                        Otimizar rota
                    </PrimaryButton>
                </div>
                <RouteOptimizerWizard
                    open={wizardOpen}
                    onClose={() => setWizardOpen(false)}
                    technicians={technicians}
                    defaultDate={filters.date_from ?? toCalendarDateInput()}
                    defaultTechnicianId={filters.technician_id}
                />
                <div className={processing ? 'opacity-60 transition-opacity' : ''}>
                    <FieldDispatchMapPanel
                        visits={visits}
                        technicianLocations={technicianLocations}
                        filters={filters}
                        statusEntity={statusEntity}
                    />
                </div>
            </div>
            <FieldVisitsViewAssistant route="field.dispatch.map" reloadOnly={['visits', 'filters', 'technicianLocations']} />
        </AppShell>
    );
}
