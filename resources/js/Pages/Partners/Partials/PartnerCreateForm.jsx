import PartnerForm, { defaultPartnerFormData } from '@/Pages/Partners/Partials/PartnerForm';
import { omitHiddenPartnerRoleFields } from '@/config/partnerRoleFields';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { useForm } from '@inertiajs/react';

export function PartnerCreateForm({
    partnerRole = null,
    statusDefinitions,
    customFieldDefinitions,
    brazilianStates,
    addressTypes,
    contactTypes,
    partnerOrigins,
    partnerClassifications,
    commercialResponsibles,
    requiredFields = [],
    requiredFieldMeta = [],
    formDefaults = null,
    formDefaultFieldKeys = [],
    fieldTechnicianFormProps = null,
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const storeRoute = partnerRole?.storeRoute ?? 'partners.store';
    const fixedRoleFlag = partnerRole?.flag ?? null;
    const form = useForm(
        defaultPartnerFormData(null, {
            fixedRoleFlag,
            fieldSchema: partnerRole?.fieldSchema,
            formDefaults,
        }),
    );
    const { data, setData, processing, errors } = form;

    const applyFormData = (formData) => {
        form.setData({ ...form.data, ...formData });
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);
        form.transform((payload) => omitHiddenPartnerRoleFields(payload, partnerRole?.fieldSchema));

        form.post(route(storeRoute), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            only: ['flash'],
            onSuccess: (page) => {
                if (relationKey) {
                    relationOnSuccess(onSuccess)(page);

                    return;
                }

                onSuccess?.(page);
            },
        });
    };

    return (
        <PartnerForm
            data={data}
            setData={setData}
            errors={errors}
            processing={processing}
            onSubmit={submit}
            submitLabel="Salvar"
            onCancel={onCancel}
            fixedRoleFlag={fixedRoleFlag}
            partnerRole={partnerRole}
            statusDefinitions={statusDefinitions}
            customFieldDefinitions={customFieldDefinitions}
            brazilianStates={brazilianStates}
            addressTypes={addressTypes}
            contactTypes={contactTypes}
            partnerOrigins={partnerOrigins}
            partnerClassifications={partnerClassifications}
            commercialResponsibles={commercialResponsibles}
            requiredFields={requiredFields}
            requiredFieldMeta={requiredFieldMeta}
            formDefaults={formDefaults}
            formDefaultFieldKeys={formDefaultFieldKeys}
            fieldTechnicianFormProps={fieldTechnicianFormProps}
            isCreate
            applyFormData={applyFormData}
        />
    );
}
