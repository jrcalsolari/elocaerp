import ProductForm, { defaultProductFormData } from '@/Pages/Products/Partials/ProductForm';
import { buildListQuery } from '@/utils/listPageQuery';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { useForm, usePage } from '@inertiajs/react';
import { useEffect } from 'react';

export function ProductEditForm({
    product,
    attachments,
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
    errors: _pageErrors,
    ...relatedTabProps
}) {
    const form = useForm(defaultProductFormData(product));
    const { data, setData, processing, errors } = form;
    const listFilters = usePage().props.filters ?? {};

    useEffect(() => {
        if (!product?.id) {
            return;
        }

        form.setData(defaultProductFormData(product));
        form.clearErrors();
    }, [product?.id]);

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

        form.put(route('products.update', product.id), {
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
                            _record: product.id,
                        },
                        ['products', 'filters', 'valueSummary', 'modalProps'],
                    );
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
            submitLabel="Atualizar"
            onCancel={onCancel}
            productId={product?.id ?? null}
            persistedControlMode={product?.control_mode ?? null}
            attachments={attachments}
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
            assetListReloadExtras={{
                _modal: 'edit',
                _record: product?.id ?? null,
            }}
            relatedTabs={relatedTabs}
            relatedModalProps={relatedModalProps}
            listReloadExtras={{
                _modal: 'edit',
                _record: product?.id ?? null,
            }}
            assetRelatedTabs={assetRelatedTabs}
            assetInitialTab={assetInitialTab}
            {...relatedTabProps}
        />
    );
}
