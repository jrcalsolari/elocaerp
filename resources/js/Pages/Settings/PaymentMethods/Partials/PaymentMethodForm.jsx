import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import { optionLabel } from '@/utils/formSummary';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { paymentMethodTypeOptions } from '@/config/constants';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

// Fonte única: App\Enums\PaymentMethodType (QA2-X-008).
const typeOptions = paymentMethodTypeOptions;

const scopeOptions = [
    { value: 'both', label: 'Contas a receber e a pagar' },
    { value: 'receivable', label: 'Somente a receber' },
    { value: 'payable', label: 'Somente a pagar' },
];

const autoConfirmOptions = [
    { value: 'never', label: 'Nunca' },
    { value: 'always', label: 'Sempre' },
    { value: 'receivable', label: 'Somente recebimentos' },
    { value: 'payable', label: 'Somente pagamentos' },
];

export default function PaymentMethodForm({
    record = null,
    financialAccounts = [],
    relationKey = 'paymentMethod',
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        type: 'cash',
        active: true,
        financial_account_id: '',
        scope: 'both',
        max_installments: 12,
        installment_interval_days: 30,
        first_installment_offset_days: 0,
        bank_fee: '',
        operator_fee_percent: '',
        late_fee_percent: '',
        interest_percent: '',
        auto_confirm: 'never',
        available_pdv: false,
        generates_bank_slip: false,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            type: record?.type ?? 'cash',
            active: record?.active ?? true,
            financial_account_id: record?.financial_account_id ?? '',
            scope: record?.scope ?? 'both',
            max_installments: record?.max_installments ?? 12,
            installment_interval_days: record?.installment_interval_days ?? 30,
            first_installment_offset_days: record?.first_installment_offset_days ?? 0,
            bank_fee: record?.bank_fee ?? '',
            operator_fee_percent: record?.operator_fee_percent ?? '',
            late_fee_percent: record?.late_fee_percent ?? '',
            interest_percent: record?.interest_percent ?? '',
            auto_confirm: record?.auto_confirm ?? 'never',
            available_pdv: record?.available_pdv ?? false,
            generates_bank_slip: record?.generates_bank_slip ?? false,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.payment-methods.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.payment-methods.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const percentLabel = (value) => (Number(value || 0) > 0 ? `${value}%` : null);

    return (
        <form id="payment-method-form" onSubmit={submit} className="space-y-4">
            <FormSection title="Forma de pagamento" icon="credit-card" description="Nome, tipo e onde a forma fica disponível. Parcelas e taxas vêm abaixo." collapsible={false}>
                <FormGrid>
                        <FormField label="Nome" required span={12} error={getFieldError(form.errors, 'name')}>
                            <TextInput
                                className="block w-full"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'name'))}
                            />
                        </FormField>
                        <FormField label="Tipo" span={6} error={getFieldError(form.errors, 'type')}>
                            <Select
                                value={form.data.type}
                                onChange={(e) => form.setData('type', e.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'type'))}
                            >
                                {typeOptions.map((option) => (
                                    <option key={option.value} value={option.value}>{option.label}</option>
                                ))}
                            </Select>
                        </FormField>
                        <FormField label="Disponível em" span={6} error={getFieldError(form.errors, 'scope')}>
                            <Select
                                value={form.data.scope}
                                onChange={(e) => form.setData('scope', e.target.value)}
                            >
                                {scopeOptions.map((option) => (
                                    <option key={option.value} value={option.value}>{option.label}</option>
                                ))}
                            </Select>
                        </FormField>
                </FormGrid>
            </FormSection>

            <FormDetailSection
                title="Recebimento"
                icon="building-columns"
                persistKey="payment-method:receipt"
                errors={form.errors}
                fields={['financial_account_id', 'auto_confirm']}
                summary={[
                    { label: 'Conta', value: optionLabel(financialAccounts, form.data.financial_account_id) },
                    autoConfirmOptions.find((option) => String(option.value) === String(form.data.auto_confirm))?.label,
                ]}
            >
                <FormGrid>
                    <FormField label="Conta padrão" span={6}>
                        <EntityRelationField
                            relationKey="financialAccount"
                            value={form.data.financial_account_id ?? ''}
                            onChange={(val) => form.setData('financial_account_id', val || null)}
                            options={financialAccounts}
                            allowEmpty
                        />
                    </FormField>
                    <FormField label="Confirmação automática" span={6}>
                        <Select
                            value={form.data.auto_confirm}
                            onChange={(e) => form.setData('auto_confirm', e.target.value)}
                        >
                            {autoConfirmOptions.map((option) => (
                                <option key={option.value} value={option.value}>{option.label}</option>
                            ))}
                        </Select>
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormDetailSection
                title="Parcelamento"
                icon="list-ol"
                persistKey="payment-method:installments"
                errors={form.errors}
                fields={['max_installments', 'installment_interval_days', 'first_installment_offset_days']}
                summary={[
                    Number(form.data.max_installments || 1) > 1 ? `Até ${form.data.max_installments}x` : 'À vista',
                    Number(form.data.max_installments || 1) > 1 ? `a cada ${form.data.installment_interval_days} dias` : null,
                ]}
            >
                <FormGrid>
                    <FormField label="Máx. parcelas" span={4}>
                        <TextInput
                            type="number"
                            min="1"
                            max="120"
                            className="block w-full"
                            value={form.data.max_installments}
                            onChange={(e) => form.setData('max_installments', Number(e.target.value))}
                        />
                    </FormField>
                    <FormField label="Intervalo (dias)" span={4}>
                        <TextInput
                            type="number"
                            min="1"
                            className="block w-full"
                            value={form.data.installment_interval_days}
                            onChange={(e) => form.setData('installment_interval_days', Number(e.target.value))}
                        />
                    </FormField>
                    <FormField label="1ª parcela (dias)" span={4}>
                        <TextInput
                            type="number"
                            min="0"
                            className="block w-full"
                            value={form.data.first_installment_offset_days}
                            onChange={(e) => form.setData('first_installment_offset_days', Number(e.target.value))}
                        />
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormDetailSection
                title="Taxas e encargos"
                icon="percent"
                persistKey="payment-method:fees"
                errors={form.errors}
                fields={['bank_fee', 'operator_fee_percent', 'late_fee_percent', 'interest_percent']}
                summary={[
                    Number(form.data.bank_fee || 0) > 0 ? { label: 'Banco', value: `R$ ${form.data.bank_fee}` } : null,
                    { label: 'Operadora', value: percentLabel(form.data.operator_fee_percent) },
                    { label: 'Multa', value: percentLabel(form.data.late_fee_percent) },
                    { label: 'Mora', value: percentLabel(form.data.interest_percent) },
                ]}
                emptySummary="Sem taxas"
            >
                <FormGrid>
                    <FormField label="Taxa banco (R$)" span={3}>
                        <TextInput
                            type="number"
                            step="0.01"
                            min="0"
                            className="block w-full"
                            value={form.data.bank_fee}
                            onChange={(e) => form.setData('bank_fee', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Operadora (%)" span={3}>
                        <TextInput
                            type="number"
                            step="0.01"
                            min="0"
                            className="block w-full"
                            value={form.data.operator_fee_percent}
                            onChange={(e) => form.setData('operator_fee_percent', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Multa (%)" span={3}>
                        <TextInput
                            type="number"
                            step="0.01"
                            min="0"
                            className="block w-full"
                            value={form.data.late_fee_percent}
                            onChange={(e) => form.setData('late_fee_percent', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Mora (%)" span={3}>
                        <TextInput
                            type="number"
                            step="0.01"
                            min="0"
                            className="block w-full"
                            value={form.data.interest_percent}
                            onChange={(e) => form.setData('interest_percent', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormDetailSection
                title="PDV e boleto"
                icon="cash-register"
                persistKey="payment-method:channels"
                errors={form.errors}
                fields={['available_pdv', 'generates_bank_slip']}
                summary={[
                    form.data.available_pdv ? 'No PDV' : null,
                    form.data.generates_bank_slip ? 'Gera boleto' : null,
                ]}
                emptySummary="Fora do PDV · sem boleto"
            >
                <div className="space-y-3">
                    <ToggleSwitch
                        label="Disponível no PDV"
                        checked={Boolean(form.data.available_pdv)}
                        onChange={(checked) => form.setData('available_pdv', checked)}
                    />
                    <ToggleSwitch
                        label="Gerar boleto"
                        checked={Boolean(form.data.generates_bank_slip)}
                        onChange={(checked) => form.setData('generates_bank_slip', checked)}
                    />
                </div>
            </FormDetailSection>

            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}
            <FormActions formId="payment-method-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
