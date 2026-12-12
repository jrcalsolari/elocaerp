import FormModalLayout from '@/Layouts/FormModalLayout';
import { SaleReturnCreateForm } from '@/Pages/Operation/Returns/Partials/SaleReturnCreateForm';
import { Head } from '@inertiajs/react';

export default function Create(props) {
    return (
        <>
            <Head title="Trocas e devoluções" />
            <FormModalLayout title="Trocas e devoluções" cancelHref={route('operation.returns.index')} tourOverlay="create">
                <SaleReturnCreateForm {...props} cancelHref={route('operation.returns.index')} />
            </FormModalLayout>
        </>
    );
}
