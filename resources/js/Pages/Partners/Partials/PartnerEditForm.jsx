import PartnerForm, { defaultPartnerFormData } from '@/Pages/Partners/Partials/PartnerForm';
import { omitHiddenPartnerRoleFields } from '@/config/partnerRoleFields';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export function PartnerEditForm({
    partner,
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
    relationKey = null,
    onCancel,
    onSuccess,
    attachments = [],
    relatedTabs = [],
    initialTab = null,
    relatedModalProps = null,
    fieldTechnicianFormProps = null,
    errors: _pageErrors,
    ...relatedTabProps
}) {
    const fixedRoleFlag = partnerRole?.flag ?? null;
    const updateRoute = partnerRole?.updateRoute ?? 'partners.update';

    const form = useForm(
        defaultPartnerFormData(partner, { fixedRoleFlag, fieldSchema: partnerRole?.fieldSchema }),
    );
    const { data, setData, processing, errors } = form;

    useEffect(() => {
        if (!partner?.id) {
            return;
        }

        form.setData(defaultPartnerFormData(partner, { fixedRoleFlag, fieldSchema: partnerRole?.fieldSchema }));
        form.clearErrors();
    }, [partner?.id, fixedRoleFlag, partnerRole?.fieldSchema]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);
        form.transform((payload) => omitHiddenPartnerRoleFields(payload, partnerRole?.fieldSchema));
        form.put(route(updateRoute, partner.id), {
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
            submitLabel="Atualizar"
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
            partnerId={partner?.id ?? null}
            attachments={attachments}
            relatedTabs={relatedTabs}
            initialTab={initialTab}
            relatedModalProps={relatedModalProps}
            listReloadExtras={{ _modal: 'edit', _record: partner?.id }}
            fieldTechnicianFormProps={fieldTechnicianFormProps}
            {...relatedTabProps}
        />
    );
}
