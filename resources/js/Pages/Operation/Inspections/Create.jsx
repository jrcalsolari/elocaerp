import FormModalLayout from '@/Layouts/FormModalLayout';
import { InspectionForm } from '@/Pages/Operation/Inspections/Partials/InspectionForm';
import { Head } from '@inertiajs/react';

export default function Create({ returns, assets }) {
    return (
        <>
            <Head title="Nova vistoria" />
            <FormModalLayout title="Nova vistoria" cancelHref={route('operation.inspections.index')} tourOverlay="create">
                <InspectionForm
                    returns={returns}
                    assets={assets}
                    cancelHref={route('operation.inspections.index')}
                />
            </FormModalLayout>
        </>
    );
}
