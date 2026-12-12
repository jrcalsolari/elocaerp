import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const typeOptions = [
    { value: 'cash', label: 'Dinheiro' },
    { value: 'pix', label: 'PIX' },
    { value: 'card', label: 'Cartão' },
    { value: 'bank_slip', label: 'Boleto' },
    { value: 'transfer', label: 'Transferência' },
];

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
    const showEssentialCreate = useEssentialCreateMode(record?.id);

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

    const advancedFields = (
        <>
            <FormGrid>
                <FormField label="Conta padrão" span={12}>
                    <EntityRelationField
                        relationKey="financialAccount"
                        value={form.data.financial_account_id ?? ''}
                        onChange={(val) => form.setData('financial_account_id', val || null)}
                        options={financialAccounts}
                        allowEmpty
                    />
                </FormField>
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
        </>
    );

    return (
        <form id="payment-method-form" onSubmit={submit} className="space-y-4">
            {showEssentialCreate ? (
                <>
                    <FormSection title="Forma de pagamento" icon="credit-card" description="Nome, tipo e onde a forma fica disponível." collapsible={false}>
                        <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                            <TextInput
                                className="block w-full"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'name'))}
                            />
                        </FormField>
                        <FormGrid>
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
                    <FormAdvancedSection description="Conta padrão, parcelas, taxas, PDV e boleto.">
                        {advancedFields}
                    </FormAdvancedSection>
                </>
            ) : (
                <>
                    <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                        />
                    </FormField>
                    <FormGrid>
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
                    {advancedFields}
                </>
            )}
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
