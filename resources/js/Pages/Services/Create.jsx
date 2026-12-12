import FormModalLayout from '@/Layouts/FormModalLayout';
import ServiceForm, { defaultServiceFormData } from '@/Pages/Services/Partials/ServiceForm';
import { Head, useForm } from '@inertiajs/react';

export default function Create({
    categories,
    serviceActivities,
    statusDefinitions,
    customFieldDefinitions,
    productUnits = [],
}) {
    const { data, setData, post, processing, errors } = useForm(defaultServiceFormData());

    const submit = (e) => {
        e.preventDefault();
        post(route('services.store'));
    };

    return (
        <>
            <Head title="Novo serviço" />
            <FormModalLayout title="Novo serviço" cancelHref={route('services.index')} tourOverlay="create">
                <ServiceForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Salvar"
                    cancelHref={route('services.index')}
                    categories={categories}
                    serviceActivities={serviceActivities}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    productUnits={productUnits}
                />
            </FormModalLayout>
        </>
    );
}
