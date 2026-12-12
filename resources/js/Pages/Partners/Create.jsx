import FormModalLayout from '@/Layouts/FormModalLayout';
import PartnerForm, { defaultPartnerFormData } from '@/Pages/Partners/Partials/PartnerForm';
import { Head, useForm } from '@inertiajs/react';

export default function Create(props) {
    const {
        statusDefinitions,
        customFieldDefinitions,
        brazilianStates,
        addressTypes,
        contactTypes,
        partnerOrigins,
        partnerClassifications,
        commercialResponsibles,
        requiredFields = [],
        formDefaults = null,
        formDefaultFieldKeys = [],
    } = props;
    const form = useForm(defaultPartnerFormData(null, { formDefaults }));
    const { data, setData, processing, errors } = form;

    const applyFormData = (formData) => {
        form.setData({ ...form.data, ...formData });
    };

    const submit = (e) => {
        e.preventDefault();

        if (data._existing_partner_id) {
            form.put(route('partners.update', data._existing_partner_id));
            return;
        }

        form.post(route('partners.store'));
    };

    return (
        <>
            <Head title="Novo parceiro" />
            <FormModalLayout title="Novo parceiro" cancelHref={route('partners.index')} tourOverlay="create">
                <PartnerForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Salvar"
                    cancelHref={route('partners.index')}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    brazilianStates={brazilianStates}
                    addressTypes={addressTypes}
                    contactTypes={contactTypes}
                    partnerOrigins={partnerOrigins}
                    partnerClassifications={partnerClassifications}
                    commercialResponsibles={commercialResponsibles}
                    requiredFields={requiredFields}
                    formDefaults={formDefaults}
                    formDefaultFieldKeys={formDefaultFieldKeys}
                    isCreate
                    applyFormData={applyFormData}
                />
            </FormModalLayout>
        </>
    );
}
