import FormModalLayout from '@/Layouts/FormModalLayout';
import { useConfirm } from '@/Components/ConfirmDialog';
import ProductForm, { defaultProductFormData } from '@/Pages/Products/Partials/ProductForm';
import { Head, router, useForm } from '@inertiajs/react';

export default function Edit({
    product,
    categories,
    taxGroups,
    statusDefinitions,
    customFieldDefinitions,
    supplierPartners,
    componentProducts,
    productUnits = [],
    attachments = [],
    merchandiseOrigins = [],
    requiredFields = [],
    initialTab = null,
    assets = null,
    assetFilters = {},
    assetTqlSchema = null,
    assetFieldLabels = {},
    assetWarehouses = [],
    assetBranches = [],
    assetTypes = [],
    assetRequiredFields = [],
    assetCustomFieldDefinitions = [],
    assetStatusCatalog = [],
    assetModalProps = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    relatedTabs = [],
    relatedModalProps = null,
    assetRelatedTabs = [],
    assetInitialTab = null,
    ...relatedTabProps
}) {
    const { data, setData, put, processing, errors } = useForm(defaultProductFormData(product));
    const confirm = useConfirm();

    const submit = (e) => {
        e.preventDefault();
        put(route('products.update', product.id));
    };

    const handleDelete = async () => {
        const accepted = await confirm({
            title: 'Excluir produto?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Excluir',
        });
        if (accepted) {
            router.delete(route('products.destroy', product.id));
        }
    };

    return (
        <>
            <Head title={`Editar ${product.name}`} />
            <FormModalLayout title="Editar produto" cancelHref={route('products.index')} tourOverlay="edit">
                <ProductForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Atualizar"
                    cancelHref={route('products.index')}
                    categories={categories}
                    taxGroups={taxGroups}
                    ncms={product?.ncm ? [product.ncm] : []}
                    statusDefinitions={statusDefinitions}
                    customFieldDefinitions={customFieldDefinitions}
                    supplierPartners={supplierPartners}
                    componentProducts={componentProducts}
                    productUnits={productUnits}
                    merchandiseOrigins={merchandiseOrigins}
                    requiredFields={requiredFields}
                    attachments={attachments}
                    productId={product.id}
                    persistedControlMode={product.control_mode}
                    onDelete={handleDelete}
                    initialTab={initialTab}
                    assets={assets}
                    assetFilters={assetFilters}
                    assetTqlSchema={assetTqlSchema}
                    assetFieldLabels={assetFieldLabels}
                    assetWarehouses={assetWarehouses}
                    assetBranches={assetBranches}
                    assetTypes={assetTypes}
                    assetRequiredFields={assetRequiredFields}
                    assetCustomFieldDefinitions={assetCustomFieldDefinitions}
                    assetStatusCatalog={assetStatusCatalog}
                    assetModalProps={assetModalProps}
                    productLabels={productLabels}
                    printConfigs={printConfigs}
                    labelFieldCatalog={labelFieldCatalog}
                    relatedTabs={relatedTabs}
                    relatedModalProps={relatedModalProps}
                    listReloadExtras={{}}
                    relatedReloadOnly={['relatedModalProps']}
                    assetRelatedTabs={assetRelatedTabs}
                    assetInitialTab={assetInitialTab}
                    assetListReloadExtras={{
                        tab: 'bens',
                    }}
                    {...relatedTabProps}
                />
            </FormModalLayout>
        </>
    );
}
