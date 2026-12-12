import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

const accountTypes = [
    { value: 'asset', label: 'Ativo' },
    { value: 'liability', label: 'Passivo' },
    { value: 'equity', label: 'Patrimônio líquido' },
    { value: 'revenue', label: 'Receita' },
    { value: 'expense', label: 'Despesa' },
];

export default function ChartOfAccountForm({ parentOptions, record = null, relationKey = 'chartOfAccount', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        code: '',
        name: '',
        type: 'revenue',
        dre_group: '',
        parent_id: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            code: record?.code ?? '',
            name: record?.name ?? '',
            type: record?.type ?? 'revenue',
            dre_group: record?.dre_group ?? '',
            parent_id: record?.parent_id ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.chart-of-accounts.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.chart-of-accounts.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    const filteredParentOptions = isEdit
        ? parentOptions.filter((option) => option.id !== record.id)
        : parentOptions;

    return (
        <form id="chart-of-account-form" onSubmit={submit} className="space-y-4">
            <FormField label="Código" required error={getFieldError(form.errors, 'code')}>
                <TextInput
                    className="block w-full"
                    value={form.data.code}
                    onChange={(e) => form.setData('code', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'code'))}
                />
            </FormField>
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>
            <FormField label="Tipo" required error={getFieldError(form.errors, 'type')}>
                <Select
                    value={form.data.type}
                    onChange={(e) => form.setData('type', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'type'))}
                >
                    {accountTypes.map((type) => (
                        <option key={type.value} value={type.value}>{type.label}</option>
                    ))}
                </Select>
            </FormField>
            <FormField label="Grupo DRE" error={getFieldError(form.errors, 'dre_group')}>
                <TextInput
                    className="block w-full"
                    value={form.data.dre_group}
                    onChange={(e) => form.setData('dre_group', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'dre_group'))}
                />
            </FormField>
            <FormField label="Conta pai" error={getFieldError(form.errors, 'parent_id')}>
                <EntityRelationField
                    relationKey="chartOfAccount"
                    value={form.data.parent_id ?? ''}
                    onChange={(val) => form.setData('parent_id', val || null)}
                    options={filteredParentOptions}
                    allowEmpty
                    hasError={Boolean(getFieldError(form.errors, 'parent_id'))}
                />
            </FormField>
            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}
            <FormActions formId="chart-of-account-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
