import FormModalLayout from '@/Layouts/FormModalLayout';
import CommercialDocumentForm, { defaultCommercialDocumentFormData } from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import { defaultPriceTableId as resolveDefaultPriceTableId } from '@/utils/priceTable';
import { reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { Head, useForm } from '@inertiajs/react';

export default function Create({
    partners,
    products,
    serviceProducts,
    paymentMethods,
    salesChannels,
    carriers,
    representatives,
    branches = [],
    warehouses = [],
    priceTables = [],
    priceTableItems = [],
    rentalPriceTables = [],
    rentalPriceTableItems = [],
    defaultSalePriceTableId = '',
    initialPartnerId = '',
    stockPositions = {},
    sequencePreview = '',
}) {
    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    // Depósito padrão vem da filial escolhida (QA2-COM-014), nunca o primeiro da lista geral.
    const defaultWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id));
    const defaultPriceTableId = defaultSalePriceTableId || resolveDefaultPriceTableId(priceTables);

    const defaultPaymentMethod = paymentMethods.length === 1 ? paymentMethods[0] : null;

    const { data, setData, post, processing, errors } = useForm({
        ...defaultCommercialDocumentFormData('quotation'),
        branch_id: mainBranch?.id ?? '',
        warehouse_id: defaultWarehouse?.id ?? '',
        price_table_id: defaultPriceTableId,
        payment_method_id: defaultPaymentMethod?.id ?? '',
        payment_method: defaultPaymentMethod?.id ?? '',
        partner_id: resolveInitialPartnerId({ partners, initialPartnerId }),
        items: [],
    });

    const refreshContext = (patch = {}) => {
        const items = patch.items ?? data.items;
        const productIds = items.map((item) => item.product_id).filter(Boolean);

        reloadWorkspacePartial(
            {
                branch_id: (patch.branch_id ?? data.branch_id) || undefined,
                warehouse_id: (patch.warehouse_id ?? data.warehouse_id) || undefined,
                product_ids: productIds,
            },
            ['priceTables', 'priceTableItems', 'rentalPriceTables', 'rentalPriceTableItems', 'stockPositions', 'sequencePreview'],
        );
    };

    const submit = (e) => {
        e.preventDefault();
        post(route('commercial.quotations.store'));
    };

    return (
        <>
            <Head title="Novo orçamento" />
            <FormModalLayout title="Novo orçamento" cancelHref={route('commercial.quotations.index')} tourOverlay="create">
                <CommercialDocumentForm
                    data={data}
                    setData={setData}
                    errors={errors}
                    processing={processing}
                    onSubmit={submit}
                    submitLabel="Salvar orçamento"
                    cancelHref={route('commercial.quotations.index')}
                    partners={partners}
                    products={products}
                    serviceProducts={serviceProducts}
                    paymentMethods={paymentMethods}
                    salesChannels={salesChannels}
                    carriers={carriers}
                    representatives={representatives}
                    branches={branches}
                    warehouses={warehouses}
                    priceTables={priceTables}
                    priceTableItems={priceTableItems}
                    rentalPriceTables={rentalPriceTables}
                    rentalPriceTableItems={rentalPriceTableItems}
                    stockPositions={stockPositions}
                    sequencePreview={sequencePreview}
                    onContextChange={refreshContext}
                    documentType="quotation"
                />
            </FormModalLayout>
        </>
    );
}
