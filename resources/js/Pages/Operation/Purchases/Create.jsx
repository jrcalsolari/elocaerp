import FormModalLayout from '@/Layouts/FormModalLayout';
import { PurchaseCreateForm } from '@/Pages/Operation/Purchases/Partials/PurchaseCreateForm';
import { Head } from '@inertiajs/react';

export default function Create({ branches }) {
    return (
        <>
            <Head title="Nova compra" />
            <FormModalLayout title="Nova compra" cancelHref={route('operation.purchases.index')} tourOverlay="create">
                <PurchaseCreateForm
                    branches={branches}
                    cancelHref={route('operation.purchases.index')}
                />
            </FormModalLayout>
        </>
    );
}
