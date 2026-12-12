import FieldVisitsViewAssistant from '@/Components/Ai/FieldVisitsViewAssistant';
import AppShell from '@/Layouts/AppShell';
import FieldDispatchCalendar from '@/Pages/Field/Dispatch/Partials/FieldDispatchCalendar';
import FieldDispatchToolbar from '@/Pages/Field/Dispatch/FieldDispatchToolbar';
import FieldDispatchViewTabs from '@/Pages/Field/Dispatch/FieldDispatchViewTabs';
import { useTenantChannel } from '@/hooks/useTenantChannel';
import RouteOptimizerWizard from '@/Pages/Field/Dispatch/Partials/RouteOptimizerWizard';
import PrimaryButton from '@/Components/PrimaryButton';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Calendar({ calendar, technicians, filters, statusEntity }) {
    const [processingMonth, setProcessingMonth] = useState(false);
    const [wizardOpen, setWizardOpen] = useState(false);

    useTenantChannel('field.dispatch', '.field.visit.updated', () => {
        router.reload({ only: ['visits', 'calendar'], preserveScroll: true });
    });

    return (
        <AppShell header="Despacho de campo">
            <Head title="Calendário de visitas" />
            <div className="space-y-4 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <FieldDispatchViewTabs filters={filters} />
                </div>
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <FieldDispatchToolbar
                        mode="calendar"
                        filters={filters}
                        technicians={technicians}
                        reloadOnly={['visits', 'calendar', 'filters']}
                        onLoadingChange={setProcessingMonth}
                    />
                    <PrimaryButton type="button" onClick={() => setWizardOpen(true)}>
                        Otimizar rota
                    </PrimaryButton>
                </div>
                <RouteOptimizerWizard
                    open={wizardOpen}
                    onClose={() => setWizardOpen(false)}
                    technicians={technicians}
                    defaultDate={`${filters.calendar_month ?? new Date().toISOString().slice(0, 7)}-01`}
                    defaultTechnicianId={filters.technician_id}
                />
                <FieldDispatchCalendar
                    calendar={calendar}
                    filters={filters}
                    statusEntity={statusEntity}
                    processingMonth={processingMonth}
                />
            </div>
            <FieldVisitsViewAssistant route="field.dispatch.calendar" reloadOnly={['visits', 'calendar', 'filters']} />
        </AppShell>
    );
}
