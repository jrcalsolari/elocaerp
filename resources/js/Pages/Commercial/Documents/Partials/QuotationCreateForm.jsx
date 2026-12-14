import CommercialDocumentForm, { defaultCommercialDocumentFormData } from '@/Pages/Commercial/Partials/CommercialDocumentForm';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { resolveInitialPartnerId } from '@/utils/commercialCreateDefaults';
import { defaultPriceTableId as resolveDefaultPriceTableId } from '@/utils/priceTable';
import { reloadModalProps } from '@/hooks/useWorkspaceModal';
import { useForm } from '@inertiajs/react';

function mapRecordToForm(record) {
    const metadata = record.metadata ?? {};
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
        ...defaultCommercialDocumentFormData('quotation'),
        partner_id: customer?.partner_id ?? customer?.partner?.id ?? '',
        branch_id: record.branch_id ?? '',
        warehouse_id: record.warehouse_id ?? '',
        price_table_id: record.price_table_id ?? '',
        valid_until: record.valid_until?.slice?.(0, 10) ?? '',
        start_date: record.start_date?.slice?.(0, 10) ?? '',
        end_date: record.end_date?.slice?.(0, 10) ?? '',
        issue_date: record.issue_date?.slice?.(0, 10) ?? '',
        salesperson_id: salesperson?.partner_id ?? salesperson?.partner?.id ?? '',
        sales_channel_id: record.sales_channel_id ?? '',
        intro_text: metadata.intro_text ?? '',
        carrier_id: metadata.carrier_id ?? '',
        freight_amount: record.freight_amount ? String(record.freight_amount) : '',
        inform_delivery_address: Boolean(metadata.inform_delivery_address),
        delivery_address: metadata.delivery_address ?? '',
        discount: record.discount ? String(record.discount) : '',
        payment_method: metadata.payment_method ?? '',
        payment_method_id: metadata.payment_method_id ?? '',
        payment_terms: metadata.payment_terms ?? 'cash',
        billing_next_due_date: metadata.billing_next_due_date ?? '',
        invoice_generate_days_before: metadata.invoice_generate_days_before ?? 5,
        billing_frequency: metadata.billing_frequency ?? '1 month',
        billing_repeat_mode: metadata.billing_repeat_mode ?? 'forever',
        billing_repeat_until: metadata.billing_repeat_until ?? '',
        billing_repeat_count: metadata.billing_repeat_count ?? 12,
        billing_email_mode: metadata.billing_email_mode ?? 'none',
        generate_first_invoice: metadata.generate_first_invoice !== false,
        cost_center_id: metadata.cost_center_id ?? '',
        chart_of_account_id: metadata.chart_of_account_id ?? '',
        installments_count: metadata.installments_count ?? 2,
        payments: metadata.payments ?? [],
        tax_amount: metadata.tax_amount ?? '',
        include_taxes_in_total: Boolean(metadata.include_taxes_in_total),
        notes: record.notes ?? '',
        internal_notes: metadata.internal_notes ?? '',
        commitment_number: record.commitment_number ?? '',
        public_process_number: record.public_process_number ?? '',
        public_contract_number: record.public_contract_number ?? '',
        purchase_order_number: record.purchase_order_number ?? '',
        coproperty_cib: record.coproperty_cib ?? '',
        labor_assignment: Boolean(record.labor_assignment),
        presencial_dispensa_licitacao: Boolean(record.presencial_dispensa_licitacao),
        items,
    };
}

export function QuotationCreateForm({
    partners,
    products,
    serviceProducts,
    paymentMethods,
    salesChannels = [],
    carriers,
    representatives,
    branches = [],
    warehouses = [],
    costCenters = [],
    chartOfAccounts = [],
    priceTables = [],
    priceTableItems = [],
    rentalPriceTables = [],
    rentalPriceTableItems = [],
    defaultSalePriceTableId = '',
    initialPartnerId = '',
    stockPositions = {},
    sequencePreview = '',
    record = null,
    duplicateSourceId = null,
    relationKey = null,
    onCancel,
    onSuccess,
}) {
    const isEditing = Boolean(record?.id);
    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    // Depósito padrão vem da filial escolhida (QA2-COM-014), nunca o primeiro da lista geral.
    const defaultWarehouse = warehouses.find((warehouse) => String(warehouse.branch_id) === String(mainBranch?.id));
    const defaultPriceTableId = defaultSalePriceTableId || resolveDefaultPriceTableId(priceTables);
    const defaultPaymentMethod = paymentMethods.length === 1 ? paymentMethods[0] : null;

    const form = useForm(
        record
            ? mapRecordToForm(record)
            : {
                ...defaultCommercialDocumentFormData('quotation'),
                branch_id: mainBranch?.id ?? '',
                warehouse_id: defaultWarehouse?.id ?? '',
                price_table_id: defaultPriceTableId,
                payment_method_id: defaultPaymentMethod?.id ?? '',
                payment_method: defaultPaymentMethod?.id ?? '',
                partner_id: resolveInitialPartnerId({ partners, initialPartnerId }),
                items: [],
            },
    );
    const { data, setData, processing, errors } = form;

    const refreshContext = (patch = {}) => {
        const items = patch.items ?? data.items;
        const productIds = items.map((item) => item.product_id).filter(Boolean);

        reloadModalProps({
            _modal: isEditing ? 'edit-quotation' : (duplicateSourceId ? 'duplicate' : 'quotation'),
            ...(isEditing || duplicateSourceId
                ? { _record: isEditing ? record.id : duplicateSourceId }
                : {}),
            branch_id: (patch.branch_id ?? data.branch_id) || undefined,
            warehouse_id: (patch.warehouse_id ?? data.warehouse_id) || undefined,
            product_ids: productIds,
        }, ['modalProps', 'documentFormProps']);
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEditing) {
            form.put(route('commercial.quotations.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('commercial.quotations.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <CommercialDocumentForm
            data={data}
            setData={setData}
            errors={errors}
            processing={processing}
            onSubmit={submit}
            submitLabel={isEditing ? 'Salvar alterações' : 'Salvar orçamento'}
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
            costCenters={costCenters}
            chartOfAccounts={chartOfAccounts}
            priceTables={priceTables}
            priceTableItems={priceTableItems}
            rentalPriceTables={rentalPriceTables}
            rentalPriceTableItems={rentalPriceTableItems}
            stockPositions={stockPositions}
            sequencePreview={isEditing ? '' : sequencePreview}
            onContextChange={refreshContext}
            documentType="quotation"
            documentId={record?.id ?? null}
            attachments={record?.attachments ?? []}
        />
    );
}
