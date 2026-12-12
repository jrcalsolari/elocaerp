import FormModalLayout from '@/Layouts/FormModalLayout';
import { ServiceOrderCreateForm } from '@/Pages/Operation/ServiceOrders/Partials/ServiceOrderForm';
import { Head } from '@inertiajs/react';

export default function Create(props) {
    return (
        <>
            <Head title="Nova ordem de serviço" />
            <FormModalLayout title="Nova ordem de serviço" cancelHref={route('operation.service-orders.index')} tourOverlay="create">
                <ServiceOrderCreateForm
                    {...props}
                    cancelHref={route('operation.service-orders.index')}
                />
            </FormModalLayout>
        </>
    );
}
