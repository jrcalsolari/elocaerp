import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { getFieldError } from '@/utils/formErrors';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function PdvRegisterForm({
    record = null,
    branches = [],
    financialAccounts = [],
    relationKey = 'pdvRegister',
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        code: '',
        branch_id: branches[0]?.id ?? '',
        financial_account_id: financialAccounts[0]?.id ?? '',
        active: true,
    });

    useEffect(() => {
        if (!record) {
            return;
        }

        form.setData({
            name: record.name ?? '',
            code: record.code ?? '',
            branch_id: record.branch_id ?? '',
            financial_account_id: record.financial_account_id ?? '',
            active: record.active ?? true,
        });
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();

        applyRelationTransform(form, relationKey);

        const options = {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        };

        if (isEdit) {
            form.put(route('settings.pdv-registers.update', record.id), options);
            return;
        }

        form.post(route('settings.pdv-registers.store'), options);
    };

    return (
        <form id="pdv-register-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    placeholder="Caixa 01 — Balcão"
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>

            <FormField label="Código" error={getFieldError(form.errors, 'code')}>
                <TextInput
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value)}
                    placeholder="CX01"
                />
            </FormField>

            <FormField label="Filial" required error={getFieldError(form.errors, 'branch_id')}>
                <EntityRelationField
                    relationKey="branch"
                    value={form.data.branch_id ?? ''}
                    onChange={(val) => form.setData('branch_id', val ?? '')}
                    options={branches}
                    hasError={Boolean(getFieldError(form.errors, 'branch_id'))}
                />
            </FormField>

            <FormField
                label="Conta caixa"
                required
                error={getFieldError(form.errors, 'financial_account_id')}
                hint={financialAccounts.length === 0 ? 'Nenhuma conta caixa cadastrada. Use + para criar uma nova conta financeira do tipo caixa.' : undefined}
            >
                <EntityRelationField
                    relationKey="financialAccount"
                    value={form.data.financial_account_id ?? ''}
                    onChange={(val) => form.setData('financial_account_id', val ?? '')}
                    options={financialAccounts}
                    hasError={Boolean(getFieldError(form.errors, 'financial_account_id'))}
                />
            </FormField>

            <ToggleSwitch
                checked={form.data.active}
                onChange={(checked) => form.setData('active', checked)}
                label="Ativo"
            />

            <FormActions
                formId="pdv-register-form"
                processing={form.processing}
                submitLabel={isEdit ? 'Salvar caixa' : 'Cadastrar caixa'}
                onCancel={onCancel}
            />
        </form>
    );
}
