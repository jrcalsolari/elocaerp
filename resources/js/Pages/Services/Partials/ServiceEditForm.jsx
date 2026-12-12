import ServiceForm, { defaultServiceFormData } from '@/Pages/Services/Partials/ServiceForm';
import { buildListQuery } from '@/utils/listPageQuery';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export function ServiceEditForm({
    service,
    categories,
    serviceActivities,
    statusDefinitions,
    customFieldDefinitions,
    productUnits = [],
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const form = useForm(defaultServiceFormData(service));
    const { data, setData, processing, errors } = form;
    const listFilters = usePage().props.filters ?? {};

    useEffect(() => {
        if (!service?.id) {
            return;
        }

        form.setData(defaultServiceFormData(service));
        form.clearErrors();
    }, [service?.id]);

    const submit = (e) => {
        e.preventDefault();
        const listQuery = buildListQuery(listFilters);
        applyRelationTransform(form, relationKey);

        if (!relationKey) {
            form.transform((data) => ({
                ...data,
                _list: listQuery,
            }));
        }

        form.put(route('services.update', service.id), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            ...(relationKey ? {} : { only: ['flash'] }),
            onSuccess: (page) => {
                relationOnSuccess(onSuccess)(page);
                if (!relationKey) {
                    reloadModalProps(
                        {
                            ...listQuery,
                            _modal: 'edit',
                            _record: service.id,
                        },
                        ['services', 'filters', 'valueSummary', 'modalProps'],
                    );
                }
            },
        });
    };

    return (
        <ServiceForm
            data={data}
            setData={setData}
            errors={errors}
            processing={processing}
            onSubmit={submit}
            submitLabel="Atualizar"
            onCancel={onCancel}
            categories={categories}
            serviceActivities={serviceActivities}
            statusDefinitions={statusDefinitions}
            customFieldDefinitions={customFieldDefinitions}
            productUnits={productUnits}
            serviceId={service?.id ?? null}
        />
    );
}
