import FormModalLayout from '@/Layouts/FormModalLayout';
import { ShipmentCreateForm } from '@/Pages/Operation/Shipments/Partials/ShipmentCreateForm';
import { Head } from '@inertiajs/react';

export default function Create({ documents, products, warehouses, branches, carriers, stockByProductWarehouse = {} }) {
    return (
        <>
            <Head title="Novo envio" />
            <FormModalLayout title="Novo envio" cancelHref={route('operation.shipments.index')} tourOverlay="create">
                <ShipmentCreateForm
                    documents={documents}
                    products={products}
                    warehouses={warehouses}
                    branches={branches}
                    carriers={carriers}
                    stockByProductWarehouse={stockByProductWarehouse}
                    cancelHref={route('operation.shipments.index')}
                />
            </FormModalLayout>
        </>
    );
}
