import FormActions from '@/Components/Form/FormActions';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function TaxGroupForm({ record = null, relationKey = 'taxGroup', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        description: '',
        is_default: false,
        active: true,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            description: record?.description ?? '',
            is_default: record?.is_default ?? false,
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('fiscal.tax-groups.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('fiscal.tax-groups.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="tax-group-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput className="block w-full" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} hasError={Boolean(getFieldError(form.errors, 'name'))} />
            </FormField>
            <FormField label="Descrição" error={getFieldError(form.errors, 'description')}>
                <TextInput className="block w-full" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
            </FormField>
            <ToggleGroup>
                <ToggleOption
                    label="Padrão"
                    checked={Boolean(form.data.is_default)}
                    onChange={(checked) => form.setData('is_default', checked)}
                />
                <ToggleOption
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            </ToggleGroup>
            <FormActions formId="tax-group-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
