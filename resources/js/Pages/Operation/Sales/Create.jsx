import FormModalLayout from '@/Layouts/FormModalLayout';
import { SaleCreateForm } from '@/Pages/Operation/Sales/Partials/SaleCreateForm';
import { Head } from '@inertiajs/react';

export default function Create(props) {
    return (
        <>
            <Head title="Nova venda" />
            <FormModalLayout title="Nova venda" cancelHref={route('operation.sales.index')} tourOverlay="create">
                <SaleCreateForm
                    {...props}
                    cancelHref={route('operation.sales.index')}
                />
            </FormModalLayout>
        </>
    );
}
