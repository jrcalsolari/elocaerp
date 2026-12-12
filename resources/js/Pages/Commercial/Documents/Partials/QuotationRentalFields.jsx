import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormSection from '@/Components/FormSection';
import TextInput from '@/Components/TextInput';
import DropdownSelect from '@/Components/Form/DropdownSelect';
import {
    BILLING_EMAIL_MODE_OPTIONS,
    BILLING_FREQUENCY_OPTIONS,
    BILLING_REPEAT_MODE_OPTIONS,
    INVOICE_DAYS_BEFORE_OPTIONS,
} from '@/config/quotationConversion';
import { getFieldError } from '@/utils/formErrors';

export default function QuotationRentalFields({
    data,
    setData,
    errors = {},
    paymentMethods = [],
    costCenters = [],
    chartOfAccounts = [],
    required = false,
    defaultOpen = false,
}) {
    const hint = required
        ? 'Obrigatório para gerar a locação.'
        : 'Opcional no orçamento. Na conversão estes campos passam a ser obrigatórios.';

    return (
        <FormSection
            title="Locação"
            icon="key"
            dataTourSection="datas"
            description={hint}
            defaultOpen={defaultOpen || required}
        >
            <FormGrid>
                <FormField label="Início" htmlFor="start_date" span={3} required={required} error={getFieldError(errors, 'start_date')}>
                    <TextInput id="start_date" type="date" className="block w-full" value={data.start_date ?? ''} onChange={(e) => setData('start_date', e.target.value)} />
                </FormField>
                <FormField label="Fim" htmlFor="end_date" span={3} error={getFieldError(errors, 'end_date')}>
                    <TextInput id="end_date" type="date" className="block w-full" value={data.end_date ?? ''} onChange={(e) => setData('end_date', e.target.value)} />
                </FormField>
                <FormField
                    label="Próximo vencimento"
                    span={3}
                    required={required}
                    hint="Os demais vencimentos saem desta data."
                    error={getFieldError(errors, 'billing_next_due_date')}
                >
                    <TextInput type="date" className="block w-full" value={data.billing_next_due_date ?? ''} onChange={(e) => setData('billing_next_due_date', e.target.value)} />
                </FormField>
                <FormField label="Gerar fatura" span={3} required={required} error={getFieldError(errors, 'invoice_generate_days_before')}>
                    <DropdownSelect
                        value={data.invoice_generate_days_before ?? 5}
                        onChange={(value) => setData('invoice_generate_days_before', Number(value))}
                        options={INVOICE_DAYS_BEFORE_OPTIONS}
                    />
                </FormField>
                <FormField label="Repetir fatura" htmlFor="billing_frequency" span={3} required={required} error={getFieldError(errors, 'billing_frequency')}>
                    <DropdownSelect
                        value={data.billing_frequency ?? '1 month'}
                        onChange={(value) => setData('billing_frequency', value)}
                        options={BILLING_FREQUENCY_OPTIONS}
                    />
                </FormField>
                <FormField label="Quantas vezes" span={3} required={required} error={getFieldError(errors, 'billing_repeat_mode')}>
                    <DropdownSelect
                        value={data.billing_repeat_mode ?? 'forever'}
                        onChange={(value) => setData('billing_repeat_mode', value)}
                        options={BILLING_REPEAT_MODE_OPTIONS}
                    />
                </FormField>
                {data.billing_repeat_mode === 'until_date' && (
                    <FormField label="Até" span={3} required={required} error={getFieldError(errors, 'billing_repeat_until')}>
                        <TextInput type="date" className="block w-full" value={data.billing_repeat_until ?? ''} onChange={(e) => setData('billing_repeat_until', e.target.value)} />
                    </FormField>
                )}
                {data.billing_repeat_mode === 'count' && (
                    <FormField label="Nº de vezes" span={3} required={required} error={getFieldError(errors, 'billing_repeat_count')}>
                        <TextInput type="number" min="1" className="block w-full" value={data.billing_repeat_count ?? 12} onChange={(e) => setData('billing_repeat_count', e.target.value)} />
                    </FormField>
                )}
                <FormField label="Forma de pagamento" htmlFor="payment_method_id" span={3} required={required} error={getFieldError(errors, 'payment_method_id')}>
                    <EntityRelationField
                        relationKey="paymentMethod"
                        value={data.payment_method_id ?? ''}
                        onChange={(value) => setData('payment_method_id', value)}
                        options={paymentMethods}
                        hasError={Boolean(getFieldError(errors, 'payment_method_id'))}
                    />
                </FormField>
                <FormField label="Enviar por e-mail" span={3} error={getFieldError(errors, 'billing_email_mode')}>
                    <DropdownSelect
                        value={data.billing_email_mode ?? 'none'}
                        onChange={(value) => setData('billing_email_mode', value)}
                        options={BILLING_EMAIL_MODE_OPTIONS}
                    />
                </FormField>
                {costCenters.length > 0 && (
                    <FormField label="Centro de custo" span={3} error={getFieldError(errors, 'cost_center_id')}>
                        <EntityRelationField
                            relationKey="costCenter"
                            value={data.cost_center_id ?? ''}
                            onChange={(value) => setData('cost_center_id', value || '')}
                            options={costCenters}
                            allowEmpty
                        />
                    </FormField>
                )}
                {chartOfAccounts.length > 0 && (
                    <FormField label="Plano de contas" span={3} error={getFieldError(errors, 'chart_of_account_id')}>
                        <EntityRelationField
                            relationKey="chartOfAccount"
                            value={data.chart_of_account_id ?? ''}
                            onChange={(value) => setData('chart_of_account_id', value || '')}
                            options={chartOfAccounts}
                            allowEmpty
                        />
                    </FormField>
                )}
                <div className="col-span-full">
                    <ToggleSwitch
                        label="Gerar a primeira fatura na conversão"
                        checked={Boolean(data.generate_first_invoice)}
                        onChange={(checked) => setData('generate_first_invoice', checked)}
                    />
                </div>
            </FormGrid>
        </FormSection>
    );
}
