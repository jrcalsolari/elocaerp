import ServiceForm, { defaultServiceFormData } from '@/Pages/Services/Partials/ServiceForm';
import { buildListQuery } from '@/utils/listPageQuery';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { reloadListData } from '@/utils/workspacePartialVisit';
import { useForm, usePage } from '@inertiajs/react';

export function ServiceCreateForm({
    categories,
    serviceActivities,
    statusDefinitions,
    customFieldDefinitions,
    productUnits = [],
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const form = useForm(defaultServiceFormData());
    const { data, setData, processing, errors } = form;
    const listFilters = usePage().props.filters ?? {};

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

        form.post(route('services.store'), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            ...(relationKey ? {} : { only: ['flash'] }),
            onSuccess: (page) => {
                relationOnSuccess(onSuccess)(page);
                if (!relationKey) {
                    reloadListData(listQuery, ['services', 'filters', 'valueSummary']);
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
            submitLabel="Salvar"
            onCancel={onCancel}
            categories={categories}
            serviceActivities={serviceActivities}
            statusDefinitions={statusDefinitions}
            customFieldDefinitions={customFieldDefinitions}
            productUnits={productUnits}
        />
    );
}
