import ProductForm, { defaultProductFormData } from '@/Pages/Products/Partials/ProductForm';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { buildListQuery } from '@/utils/listPageQuery';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { reloadListData } from '@/utils/workspacePartialVisit';
import { useForm, usePage } from '@inertiajs/react';

export function ProductCreateForm({
    categories,
    taxGroups,
    statusDefinitions,
    customFieldDefinitions,
    supplierPartners,
    componentProducts,
    productUnits = [],
    merchandiseOrigins = [],
    requiredFields = [],
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const companyModules = useCompanyModules();
    const form = useForm(defaultProductFormData(null, {
        rentals: companyModules.has('rentals'),
        sales: companyModules.has('sales'),
    }));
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

        form.post(route('products.store'), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            ...(relationKey ? {} : { only: ['flash'] }),
            onSuccess: (page) => {
                relationOnSuccess(onSuccess)(page);
                if (!relationKey) {
                    reloadListData(listQuery, ['products', 'filters', 'valueSummary']);
                }
            },
        });
    };

    return (
        <ProductForm
            data={data}
            setData={setData}
            errors={errors}
            processing={processing}
            onSubmit={submit}
            submitLabel="Salvar"
            onCancel={onCancel}
            categories={categories}
            taxGroups={taxGroups}
            statusDefinitions={statusDefinitions}
            customFieldDefinitions={customFieldDefinitions}
            supplierPartners={supplierPartners}
            componentProducts={componentProducts}
            productUnits={productUnits}
            merchandiseOrigins={merchandiseOrigins}
            requiredFields={requiredFields}
            compactCreate
        />
    );
}
