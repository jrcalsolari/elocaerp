import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

const typeOptions = [
    { value: 'bank', label: 'Banco' },
    { value: 'cash', label: 'Caixa' },
    { value: 'investment', label: 'Investimento' },
];

const cnabFieldLabels = {
    agency_digit: 'Dígito agência',
    account_digit: 'Dígito conta',
    wallet: 'Carteira',
    wallet_variation: 'Variação carteira',
    convenio: 'Convênio',
    beneficiary_code: 'Código beneficiário',
    client_code: 'Código cliente',
    transmission_code: 'Código transmissão',
    posto: 'Posto',
    ios: 'IOS',
    cnab_layout: 'Layout CNAB',
    next_our_number: 'Próximo nosso número',
    next_remittance_number: 'Próximo seq. remessa',
};

const defaultCnabFields = {
    agency_digit: '',
    account_digit: '',
    wallet: '',
    wallet_variation: '',
    convenio: '',
    beneficiary_code: '',
    client_code: '',
    transmission_code: '',
    posto: '',
    ios: '',
    cnab_layout: '400',
    next_our_number: 1,
    next_remittance_number: 1,
    cnab_enabled: false,
};

export default function FinancialAccountForm({
    record = null,
    relationKey = 'financialAccount',
    bankCapabilities = [],
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        type: 'bank',
        bank_code: '',
        agency: '',
        account_number: '',
        active: true,
        ...defaultCnabFields,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            type: record?.type ?? 'bank',
            bank_code: record?.bank_code ?? '',
            agency: record?.agency ?? '',
            account_number: record?.account_number ?? '',
            active: record?.active ?? true,
            agency_digit: record?.agency_digit ?? '',
            account_digit: record?.account_digit ?? '',
            wallet: record?.wallet ?? '',
            wallet_variation: record?.wallet_variation ?? '',
            convenio: record?.convenio ?? '',
            beneficiary_code: record?.beneficiary_code ?? '',
            client_code: record?.client_code ?? '',
            transmission_code: record?.transmission_code ?? '',
            posto: record?.posto ?? '',
            ios: record?.ios ?? '',
            cnab_layout: record?.cnab_layout ?? '400',
            next_our_number: record?.next_our_number ?? 1,
            next_remittance_number: record?.next_remittance_number ?? 1,
            cnab_enabled: record?.cnab_enabled ?? false,
        });
        form.clearErrors();
    }, [record?.id]);

    const capability = useMemo(() => {
        const normalized = String(form.data.bank_code ?? '').replace(/\D/g, '').padStart(3, '0');

        return bankCapabilities.find((item) => item.bankCode === normalized) ?? null;
    }, [bankCapabilities, form.data.bank_code]);

    const requiredExtraFields = capability?.requiredAccountFields ?? [];

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.financial-accounts.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.financial-accounts.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const cnabFields = ['wallet', 'wallet_variation', 'convenio', 'beneficiary_code', 'client_code', 'transmission_code', 'posto', 'ios']
        .filter((field) => requiredExtraFields.includes(field) || ! capability);

    return (
        <form id="financial-account-form" onSubmit={submit} className="space-y-4">
            <FormSection title="Conta" icon="building-columns" description="Nome e tipo da conta financeira." collapsible={false}>
                <FormGrid>
                    <FormField label="Nome" span={8} required error={getFieldError(form.errors, 'name')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'name'))}
                        />
                    </FormField>
                    <FormField label="Tipo" span={4} error={getFieldError(form.errors, 'type')}>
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
                </FormGrid>
                {isEdit && (
                    <div className="mt-4">
                        <ToggleSwitch
                            label="Ativo"
                            checked={Boolean(form.data.active)}
                            onChange={(checked) => form.setData('active', checked)}
                        />
                    </div>
                )}
            </FormSection>

            <FormSection title="Dados bancários" icon="building-columns" description="Banco, agência e número da conta.">
                <FormGrid>
                    <FormField label="Código banco" span={4} error={getFieldError(form.errors, 'bank_code')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.bank_code}
                            onChange={(e) => form.setData('bank_code', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'bank_code'))}
                        />
                    </FormField>
                    <FormField label="Agência" span={4} error={getFieldError(form.errors, 'agency')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.agency}
                            onChange={(e) => form.setData('agency', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'agency'))}
                        />
                    </FormField>
                    <FormField label="Dígito agência" span={4} error={getFieldError(form.errors, 'agency_digit')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.agency_digit}
                            onChange={(e) => form.setData('agency_digit', e.target.value)}
                        />
                    </FormField>
                    <FormField label="Número da conta" span={6} error={getFieldError(form.errors, 'account_number')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.account_number}
                            onChange={(e) => form.setData('account_number', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'account_number'))}
                        />
                    </FormField>
                    <FormField label="Dígito conta" span={6} error={getFieldError(form.errors, 'account_digit')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.account_digit}
                            onChange={(e) => form.setData('account_digit', e.target.value)}
                        />
                    </FormField>
                </FormGrid>
                {capability && (
                    <p className="mt-3 text-xs text-gray-500">
                        {capability.name}
                        {capability.pendingLayout ? ' — layout em implementação' : ` — CNAB ${capability.layouts?.join(', ') ?? ''}`}
                    </p>
                )}
            </FormSection>

            {form.data.type === 'bank' && (
                <FormSection title="Cobrança CNAB" icon="file-invoice" description="Layout e dados exigidos pelo banco para remessa.">
                    <ToggleSwitch
                        label="Cobrança CNAB habilitada"
                        checked={Boolean(form.data.cnab_enabled)}
                        onChange={(checked) => form.setData('cnab_enabled', checked)}
                    />

                    {form.data.cnab_enabled && (
                        <FormGrid className="mt-4">
                            <FormField label="Layout CNAB" span={4} error={getFieldError(form.errors, 'cnab_layout')}>
                                <Select
                                    value={form.data.cnab_layout}
                                    onChange={(e) => form.setData('cnab_layout', e.target.value)}
                                >
                                    <option value="400">400</option>
                                    <option value="240">240</option>
                                </Select>
                            </FormField>

                            {cnabFields.map((field) => (
                                <FormField
                                    key={field}
                                    span={4}
                                    label={cnabFieldLabels[field]}
                                    required={requiredExtraFields.includes(field)}
                                    error={getFieldError(form.errors, field)}
                                >
                                    <TextInput
                                        className="block w-full"
                                        value={form.data[field]}
                                        onChange={(e) => form.setData(field, e.target.value)}
                                    />
                                </FormField>
                            ))}

                            {isEdit && (
                                <>
                                    <FormField label="Próximo nosso número" span={4} error={getFieldError(form.errors, 'next_our_number')}>
                                        <TextInput
                                            type="number"
                                            min={1}
                                            className="block w-full"
                                            value={form.data.next_our_number}
                                            onChange={(e) => form.setData('next_our_number', Number(e.target.value))}
                                        />
                                    </FormField>
                                    <FormField label="Próximo seq. remessa" span={4} error={getFieldError(form.errors, 'next_remittance_number')}>
                                        <TextInput
                                            type="number"
                                            min={1}
                                            className="block w-full"
                                            value={form.data.next_remittance_number}
                                            onChange={(e) => form.setData('next_remittance_number', Number(e.target.value))}
                                        />
                                    </FormField>
                                </>
                            )}
                        </FormGrid>
                    )}
                </FormSection>
            )}

            <FormActions formId="financial-account-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
