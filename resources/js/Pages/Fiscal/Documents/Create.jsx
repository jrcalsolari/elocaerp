import FormModalLayout from '@/Layouts/FormModalLayout';
import { FiscalDocumentCreateForm } from '@/Pages/Fiscal/Documents/Partials/FiscalDocumentCreateForm';
import { Head } from '@inertiajs/react';

export default function Create({ documents, partners, branches, defaults = {} }) {
    return (
        <>
            <Head title="Novo documento fiscal" />
            <FormModalLayout title="Novo documento fiscal" cancelHref={route('fiscal.documents.index')} tourOverlay="create">
                <FiscalDocumentCreateForm
                    documents={documents}
                    partners={partners}
                    branches={branches}
                    defaults={defaults}
                    cancelHref={route('fiscal.documents.index')}
                />
            </FormModalLayout>
        </>
    );
}
