import FormModalLayout from '@/Layouts/FormModalLayout';
import { RentalReturnCreateForm } from '@/Pages/Operation/RentalReturns/Partials/RentalReturnCreateForm';
import { Head } from '@inertiajs/react';

export default function Create(props) {
    return (
        <>
            <Head title="Novo retorno de locação" />
            <FormModalLayout title="Novo retorno de locação" cancelHref={route('operation.rental-returns.index')} tourOverlay="create">
                <RentalReturnCreateForm
                    {...props}
                    cancelHref={route('operation.rental-returns.index')}
                />
            </FormModalLayout>
        </>
    );
}
