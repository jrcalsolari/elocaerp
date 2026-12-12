import FormModalLayout from '@/Layouts/FormModalLayout';
import ProductForm, { defaultProductFormData } from '@/Pages/Products/Partials/ProductForm';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { Head, useForm } from '@inertiajs/react';

export default function Create({
    categories,
    taxGroups,
    statusDefinitions,
    customFieldDefinitions,
    supplierPartners,
    componentProducts,
    productUnits = [],
    merchandiseOrigins = [],
    requiredFields = [],
}) {
    const companyModules = useCompanyModules();
    const { data, setData, post, processing, errors } = useForm(defaultProductFormData(null, {
        rentals: companyModules.has('rentals'),
        sales: companyModules.has('sales'),
    }));

    const submit = (e) => {
        e.preventDefault();
        post(route('products.store'));
    };

    return (
        <>
            <Head title="Novo produto" />
            <FormModalLayout title="Novo produto" cancelHref={route('products.index')} tourOverlay="create">
                <ProductForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Salvar"
                    cancelHref={route('products.index')}
                    categories={categories}
                    taxGroups={taxGroups}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    supplierPartners={supplierPartners}
                    componentProducts={componentProducts}
                    productUnits={productUnits}
                    merchandiseOrigins={merchandiseOrigins}
                    requiredFields={requiredFields}
                />
            </FormModalLayout>
        </>
    );
}
