import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import QuotationRentalFields from '@/Pages/Commercial/Documents/Partials/QuotationRentalFields';
import { formatMoney } from '@/utils/money';
import { defaultQuotationConversionValues } from '@/config/quotationConversion';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useId } from 'react';

const formatItemCount = (count) => (count === 1 ? '1 item' : `${count} itens`);

export default function QuotationConvertForm({
    quotation,
    conversion = null,
    warehouses = [],
    defaultWarehouseId = null,
    paymentMethods = [],
    costCenters = [],
    chartOfAccounts = [],
    onCancel,
}) {
    const formId = useId();
    const metadata = quotation?.metadata ?? {};
    const defaults = defaultQuotationConversionValues();
    const form = useForm({
        ...defaults,
        // QA2-COM-050: depósito gravado ou o padrão da filial do orçamento; nunca o 1º da lista geral.
        warehouse_id: quotation?.warehouse_id || defaultWarehouseId || (warehouses.length === 1 ? warehouses[0].id : ''),
        payment_method_id: metadata.payment_method_id ?? metadata.payment_method ?? paymentMethods[0]?.id ?? '',
        payment_method: metadata.payment_method ?? '',
        payment_terms: metadata.payment_terms ?? 'cash',
        installments_count: metadata.installments_count ?? 2,
        start_date: quotation?.start_date?.slice?.(0, 10) ?? defaults.start_date,
        end_date: quotation?.end_date?.slice?.(0, 10) ?? defaults.end_date,
        billing_next_due_date: metadata.billing_next_due_date ?? defaults.billing_next_due_date,
        invoice_generate_days_before: metadata.invoice_generate_days_before ?? 5,
        billing_frequency: metadata.billing_frequency ?? '1 month',
        billing_repeat_mode: metadata.billing_repeat_mode ?? 'forever',
        billing_repeat_until: metadata.billing_repeat_until ?? '',
        billing_repeat_count: metadata.billing_repeat_count ?? 12,
        billing_email_mode: metadata.billing_email_mode ?? 'none',
        generate_first_invoice: metadata.generate_first_invoice !== false,
        cost_center_id: metadata.cost_center_id ?? '',
        chart_of_account_id: metadata.chart_of_account_id ?? '',
    });
    const { data, setData, post, processing, errors } = form;

    useEffect(() => {
        const patches = {};

        if (!data.warehouse_id && warehouses.length === 1) {
            patches.warehouse_id = warehouses[0].id;
        }

        if (!data.payment_method_id && paymentMethods.length === 1) {
            patches.payment_method_id = paymentMethods[0].id;
        }

        if (Object.keys(patches).length > 0) {
            setData((current) => ({ ...current, ...patches }));
        }
    }, [warehouses, paymentMethods]);

    const submit = (e) => {
        e.preventDefault();
        post(route('commercial.documents.convert', quotation.id), {
            preserveScroll: true,
            // QA2-COM-030: depois do sucesso o modal fecha (o toast mostra o documento gerado).
            onSuccess: () => onCancel?.(),
        });
    };

    return (
        <form id={formId} onSubmit={submit} className="space-y-5">
            {getFieldError(errors, 'convert') && (
                <div
                    role="alert"
                    data-convert-error="true"
                    className="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200"
                >
                    <i className="fa-solid fa-circle-exclamation mr-1" aria-hidden />
                    {getFieldError(errors, 'convert')}
                </div>
            )}

            {conversion?.expiry_warning && (
                <div
                    role="status"
                    data-convert-expired="true"
                    className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-100"
                >
                    <i className="fa-solid fa-triangle-exclamation mr-1" aria-hidden />
                    {conversion.expiry_warning}
                </div>
            )}

            <p className="text-sm text-gray-600 dark:text-gray-300">
                {conversion?.summary ?? 'Confira os dados obrigatórios de cada documento antes de converter. Depósito e forma de pagamento são exigidos quando houver venda.'}
            </p>

            <div className="grid gap-3 sm:grid-cols-2">
                {conversion?.has_sale && (
                    <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm dark:border-sky-900 dark:bg-sky-950/40">
                        <p className="font-medium text-sky-900 dark:text-sky-100">Pedido de venda</p>
                        <p className="mt-1 text-sky-800 dark:text-sky-200">
                            {formatItemCount((conversion.sale_count ?? 0) + (conversion.service_count ?? 0))} · {formatMoney(conversion.sale_total)}
                        </p>
                    </div>
                )}
                {conversion?.has_rental && (
                    <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-900 dark:bg-amber-950/40">
                        <p className="font-medium text-amber-900 dark:text-amber-100">Locação</p>
                        <p className="mt-1 text-amber-800 dark:text-amber-200">
                            {formatItemCount(conversion.rental_count ?? 0)} · {formatMoney(conversion.rental_total)}
                        </p>
                    </div>
                )}
            </div>

            {conversion?.has_sale && (
                <FormSection
                    title="Venda"
                    icon="cart-shopping"
                    description="Obrigatório para gerar o pedido de venda."
                    defaultOpen
                >
                    <FormGrid>
                        {warehouses.length > 1 && (
                        <FormField label="Depósito" span={6} required error={getFieldError(errors, 'warehouse_id')}>
                            <EntityRelationField
                                relationKey="warehouse"
                                value={data.warehouse_id}
                                onChange={(value) => setData('warehouse_id', value)}
                                options={warehouses}
                                hasError={Boolean(getFieldError(errors, 'warehouse_id'))}
                            />
                        </FormField>
                        )}
                        {paymentMethods.length > 1 && (
                        <FormField label="Forma de pagamento" span={6} required error={getFieldError(errors, 'payment_method_id')}>
                            <EntityRelationField
                                relationKey="paymentMethod"
                                value={data.payment_method_id}
                                onChange={(value) => setData('payment_method_id', value)}
                                options={paymentMethods}
                                hasError={Boolean(getFieldError(errors, 'payment_method_id'))}
                            />
                        </FormField>
                        )}
                        <FormField label="Condição" span={6} error={getFieldError(errors, 'payment_terms')}>
                            <Select value={data.payment_terms ?? 'cash'} onChange={(e) => setData('payment_terms', e.target.value)}>
                                <option value="cash">À vista</option>
                                <option value="installments">Parcelado</option>
                            </Select>
                        </FormField>
                        {data.payment_terms === 'installments' && (
                            <FormField label="Parcelas" span={6} required error={getFieldError(errors, 'installments_count')}>
                                <TextInput
                                    type="number"
                                    min="2"
                                    className="block w-full"
                                    value={data.installments_count ?? 2}
                                    onChange={(e) => setData('installments_count', e.target.value)}
                                />
                            </FormField>
                        )}
                    </FormGrid>
                </FormSection>
            )}

            {conversion?.has_rental && (
                <QuotationRentalFields
                    data={data}
                    setData={setData}
                    errors={errors}
                    paymentMethods={paymentMethods}
                    costCenters={costCenters}
                    chartOfAccounts={chartOfAccounts}
                    required
                    defaultOpen
                />
            )}

            <FormActions
                formId={formId}
                processing={processing}
                submitLabel="Converter"
                onCancel={onCancel}
            />
        </form>
    );
}
