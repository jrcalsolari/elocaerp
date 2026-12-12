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

export default function WarehouseForm({
    branches,
    fieldTechnicians = [],
    record = null,
    relationKey = 'warehouse',
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const technicianLocked = isEdit && Boolean(record?.is_field_backpack && record?.field_technician_id);

    const form = useForm({
        branch_id: branches[0]?.id ?? '',
        code: '',
        name: '',
        active: true,
        is_field_backpack: false,
        field_technician_id: '',
    });

    useEffect(() => {
        form.setData({
            branch_id: record?.branch_id ?? branches[0]?.id ?? '',
            code: record?.code ?? '',
            name: record?.name ?? '',
            active: record?.active ?? true,
            is_field_backpack: Boolean(record?.is_field_backpack),
            field_technician_id: record?.field_technician_id ?? '',
        });
        form.clearErrors();
    }, [record?.id]);

    const onBackpackToggle = (checked) => {
        form.setData((data) => ({
            ...data,
            is_field_backpack: checked,
            field_technician_id: checked ? data.field_technician_id : '',
        }));
    };

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.warehouses.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.warehouses.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="warehouse-form" onSubmit={submit} className="space-y-4">
            <FormField label="Filial" required error={getFieldError(form.errors, 'branch_id')}>
                <EntityRelationField
                    relationKey="branch"
                    value={form.data.branch_id ?? ''}
                    onChange={(val) => form.setData('branch_id', val || '')}
                    options={branches}
                    hasError={Boolean(getFieldError(form.errors, 'branch_id'))}
                />
            </FormField>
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
            <ToggleSwitch
                label="Depósito mochila (colaborador de campo)"
                checked={Boolean(form.data.is_field_backpack)}
                onChange={onBackpackToggle}
            />
            <p className="text-sm text-gray-500 -mt-2">
                Estoque pessoal do colaborador (mochila). Um colaborador pode ter no máximo uma mochila.
            </p>
            {form.data.is_field_backpack && (
                <FormField
                    label="Colaborador dono do estoque"
                    htmlFor="field_technician_id"
                    required
                    error={getFieldError(form.errors, 'field_technician_id')}
                >
                    <Select
                        id="field_technician_id"
                        value={form.data.field_technician_id}
                        onChange={(e) => form.setData('field_technician_id', e.target.value)}
                        required
                        disabled={technicianLocked}
                        hasError={Boolean(getFieldError(form.errors, 'field_technician_id'))}
                    >
                        <option value="">Selecione o colaborador</option>
                        {fieldTechnicians.map((t) => (
                            <option key={t.id} value={t.id}>
                                {t.name}
                            </option>
                        ))}
                    </Select>
                    {technicianLocked && (
                        <p className="mt-1 text-xs text-gray-500">
                            O colaborador vinculado não pode ser alterado neste depósito.
                        </p>
                    )}
                </FormField>
            )}
            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}
            <FormActions formId="warehouse-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
