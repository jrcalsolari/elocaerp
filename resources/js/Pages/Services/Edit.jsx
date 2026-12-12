import FormModalLayout from '@/Layouts/FormModalLayout';
import { useConfirm } from '@/Components/ConfirmDialog';
import ServiceForm, { defaultServiceFormData } from '@/Pages/Services/Partials/ServiceForm';
import { Head, router, useForm } from '@inertiajs/react';

export default function Edit({
    service,
    categories,
    serviceActivities,
    statusDefinitions,
    customFieldDefinitions,
    productUnits = [],
}) {
    const { data, setData, put, processing, errors } = useForm(defaultServiceFormData(service));
    const confirm = useConfirm();

    const submit = (e) => {
        e.preventDefault();
        put(route('services.update', service.id));
    };

    const handleDelete = async () => {
        const accepted = await confirm({
            title: 'Excluir serviço?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Excluir',
        });
        if (accepted) {
            router.delete(route('services.destroy', service.id));
        }
    };

    return (
        <>
            <Head title={`Editar ${service.name}`} />
            <FormModalLayout title="Editar serviço" cancelHref={route('services.index')} tourOverlay="edit">
                <ServiceForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Atualizar"
                    cancelHref={route('services.index')}
                    categories={categories}
                    serviceActivities={serviceActivities}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    productUnits={productUnits}
                    serviceId={service?.id ?? null}
                    onDelete={handleDelete}
                />
            </FormModalLayout>
        </>
    );
}
