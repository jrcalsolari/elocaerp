import CommercialDocumentForm, { defaultCommercialDocumentFormData } from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { formatDate, toCalendarDateInput } from '@/utils/datetime';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import TextInput from '@/Components/TextInput';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import { defaultPriceTableId as resolveDefaultPriceTableId } from '@/utils/priceTable';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { scrollToFirstError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';

/**
 * Forma de pagamento gravada na venda: pelo id (QA2-COM-042); vendas antigas guardavam o nome ou o id em `payment_method`.
 */
function resolveRecordPaymentMethodId(metadata, paymentMethods = []) {
    const byId = metadata.payment_method_id ?? '';

    if (byId) {
        return String(byId);
    }

    const legacy = metadata.payment_method ?? '';
    const match = paymentMethods.find((method) => String(method.id) === String(legacy) || method.name === legacy);

    return match ? String(match.id) : '';
}

export function mapRecordToForm(record, paymentMethods = []) {
    const metadata = record.metadata ?? {};
    const paymentMethodId = resolveRecordPaymentMethodId(metadata, paymentMethods);
    const customer = record.parties?.find((party) => party.role === 'customer' || party.role === 'client');
    const salesperson = record.parties?.find((party) => party.role === 'salesperson');
    const items = (record.items ?? []).map((item) => ({
        product_id: item.product_id ?? '',
        description: item.description ?? item.product?.name ?? '',
        quantity: Number(item.quantity ?? 1),
        unit_price: item.unit_price ?? 0,
        is_service: Boolean(item.product?.is_service),
        commercial_intent: item.commercial_intent ?? (item.product?.is_service ? 'service' : 'sale'),
        // QA2-COM-044: o bem da frota vendido continua no item ao editar.
        asset_id: item.asset_id ?? '',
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
        // QA2-COM-041/042: o Editar mostra o frete, as observações internas e a forma/condição gravadas.
        freight_amount: Number(record.freight_amount ?? 0) > 0 ? String(record.freight_amount) : '',
        internal_notes: metadata.internal_notes ?? '',
        payment_method_id: paymentMethodId,
        payment_method: paymentMethodId,
        payment_terms: metadata.payment_terms ?? 'cash',
        installments_count: metadata.installments_count ?? 2,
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
            ? mapRecordToForm(record, paymentMethods)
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
            // QA2-X-024: a recusa pode estar numa linha fora da tela; o formulário rola até o primeiro erro.
            onError: () => window.requestAnimationFrame(() => scrollToFirstError()),
        };

        if (record?.id) {
            put(route('operation.sales.update', record.id), options);
            return;
        }

        post(route('operation.sales.store'), options);
    };

    return (
        <CommercialDocumentForm
            data={data}
            setData={setData}
            errors={errors}
            processing={processing}
            onSubmit={submit}
            submitLabel={record?.id ? 'Salvar alterações' : 'Registrar venda'}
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
            issueDetailSection={(
                <FormDetailSection
                    title="Emissão"
                    icon="calendar"
                    persistKey="sale:issue"
                    errors={errors}
                    fields={['issue_date']}
                    summary={[{ label: 'Data', value: data.issue_date ? formatDate(data.issue_date) : null }]}
                >
                    <FormGrid>
                        <FormField label="Data emissão" htmlFor="issue_date" span={4} error={errors.issue_date}>
                            <TextInput id="issue_date" type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                        </FormField>
                    </FormGrid>
                </FormDetailSection>
            )}
        />
    );
}
