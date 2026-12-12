import FormModalLayout from '@/Layouts/FormModalLayout';
import { PriceTableForm } from '@/Pages/Commercial/PriceTables/Partials/PriceTableForm';
import { Head } from '@inertiajs/react';

export default function Create() {
    return (
        <>
            <Head title="Nova tabela de preço" />
            <FormModalLayout title="Nova tabela de preço" cancelHref={route('commercial.price-tables.index')} tourOverlay="create">
                <PriceTableForm cancelHref={route('commercial.price-tables.index')} />
            </FormModalLayout>
        </>
    );
}
