import FormModalLayout from '@/Layouts/FormModalLayout';
import PartnerForm, { defaultPartnerFormData } from '@/Pages/Partners/Partials/PartnerForm';
import { Head, useForm } from '@inertiajs/react';

export default function Edit({ partner, attachments = [], statusDefinitions, customFieldDefinitions, brazilianStates, addressTypes, contactTypes, partnerOrigins, partnerClassifications, commercialResponsibles, requiredFields = [] }) {
    const { data, setData, put, processing, errors } = useForm(defaultPartnerFormData(partner));

    const submit = (e) => {
        e.preventDefault();
        put(route('partners.update', partner.id));
    };

    return (
        <>
            <Head title={`Editar ${partner.name}`} />
            <FormModalLayout title="Editar parceiro" cancelHref={route('partners.show', partner.id)} tourOverlay="edit">
                <PartnerForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Atualizar"
                    cancelHref={route('partners.show', partner.id)}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    brazilianStates={brazilianStates}
                    addressTypes={addressTypes}
                    contactTypes={contactTypes}
                    partnerOrigins={partnerOrigins}
                    partnerClassifications={partnerClassifications}
                    commercialResponsibles={commercialResponsibles}
                    requiredFields={requiredFields}
                    partnerId={partner.id}
                    attachments={attachments}
                />
            </FormModalLayout>
        </>
    );
}
