import { RentalQuickForm } from '@/Pages/Commercial/Documents/Partials/RentalQuickForm';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { Head, router } from '@inertiajs/react';

export default function Wizard(props) {
    return (
        <>
            <Head title="Nova locação" />
            <FormModalLayout title="Nova locação" cancelHref={route('commercial.rentals.index')} tourOverlay="create">
                <RentalQuickForm
                    {...props}
                    onCancel={() => router.visit(route('commercial.rentals.index'))}
                />
            </FormModalLayout>
        </>
    );
}
