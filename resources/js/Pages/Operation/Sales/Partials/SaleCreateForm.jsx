import CommercialDocumentForm, { defaultCommercialDocumentFormData } from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { toCalendarDateInput } from '@/utils/datetime';
import TextInput from '@/Components/TextInput';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import { defaultPriceTableId as resolveDefaultPriceTableId } from '@/utils/priceTable';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { useForm } from '@inertiajs/react';

function mapRecordToForm(record) {
    const customer = record.parties?.find((party) => party.role === 'customer' || party.role === 'client');
    const salesperson = record.parties?.find((party) => party.role === 'salesperson');
    const items = (record.items ?? []).map((item) => ({
        product_id: item.product_id ?? '',
        description: item.description ?? item.product?.name ?? '',
        quantity: Number(item.quantity ?? 1),
        unit_price: item.unit_price ?? 0,
        is_service: Boolean(item.product?.is_service),
        commercial_intent: item.commercial_intent ?? (item.product?.is_service ? 'service' : 'sale'),
    }));

    return {
        ...defaultCommercialDocumentFormData('sale'),
        partner_id: customer?.partner_id ?? customer?.partner?.id ?? '',
        branch_id: record.branch_id ?? '',
        warehouse_id: record.warehouse_id ?? '',
        price_table_id: record.price_table_id ?? '',
        issue_date: record.issue_date?.slice?.(0, 10) ?? toCalendarDateInput(),
        salesperson_id: salesperson?.partner_id ?? salesperson?.partner?.id ?? '',
        sales_channel_id: record.sales_channel_id ?? '',
        notes: record.notes ?? '',
        discount: record.discount ? String(record.discount) : '',
        items,
    };
}

export function SaleCreateForm({
    partners,
    products,
    serviceProducts,
    paymentMethods,
    salesChannels = [],
    carriers,
    representatives,
    branches,
    warehouses = [],
    priceTables = [],
    priceTableItems = [],
    defaultSalePriceTableId = '',
    initialPartnerId = '',
    stockPositions = {},
    record = null,
    onCancel,
    onSuccess,
    cancelHref,
}) {
    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    const defaultWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id))
        ?? warehouses[0];
    const defaultPriceTableId = defaultSalePriceTableId || resolveDefaultPriceTableId(priceTables);

    const { data, setData, post, put, processing, errors } = useForm(
        record
            ? mapRecordToForm(record)
            : {
                ...defaultCommercialDocumentFormData('sale'),
                branch_id: mainBranch?.id ?? branches[0]?.id ?? '',
                warehouse_id: defaultWarehouse?.id ?? '',
                price_table_id: defaultPriceTableId,
                issue_date: toCalendarDateInput(),
                partner_id: resolveInitialPartnerId({ partners, initialPartnerId }),
                items: [],
            },
    );

    const refreshContext = (patch = {}) => {
        const items = patch.items ?? data.items ?? [];
        const productIds = items.map((item) => item.product_id).filter(Boolean);
        const isEditing = Boolean(record?.id);

        reloadModalProps({
            _modal: isEditing ? 'edit-sale' : 'create',
            ...(isEditing ? { _record: record.id } : {}),
            branch_id: (patch.branch_id ?? data.branch_id) || undefined,
            warehouse_id: (patch.warehouse_id ?? data.warehouse_id) || undefined,
            product_ids: productIds,
        }, isEditing ? ['modalProps'] : ['createFormProps']);
    };

    const submit = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: onSuccess ?? onCancel,
        };

        if (record?.id) {
            put(route('operation.sales.update', record.id), options);
            return;
        }

        post(route('operation.sales.store'), options);
    };

    return (
        <>
            <FormGrid className="mb-4">
                <FormField label="Data emissão" htmlFor="issue_date" span={4}>
                    <TextInput id="issue_date" type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                </FormField>
            </FormGrid>
            <CommercialDocumentForm
                data={data}
                setData={setData}
                errors={errors}
                processing={processing}
                onSubmit={submit}
                submitLabel="Registrar venda"
                cancelHref={cancelHref}
                onCancel={onCancel}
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
                stockPositions={stockPositions}
                onContextChange={refreshContext}
                documentType="sale"
            />
        </>
    );
}
