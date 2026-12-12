import FormModalLayout from '@/Layouts/FormModalLayout';
import { FinancialTitleCreateForm } from '@/Pages/Financial/Titles/Partials/FinancialTitleCreateForm';
import { Head } from '@inertiajs/react';

export default function Create(props) {
    return (
        <>
            <Head title="Novo título financeiro" />
            <FormModalLayout title="Novo título financeiro" cancelHref={route('financial.titles.index')} tourOverlay="create">
                <FinancialTitleCreateForm
                    {...props}
                    cancelHref={route('financial.titles.index')}
                />
            </FormModalLayout>
        </>
    );
}
