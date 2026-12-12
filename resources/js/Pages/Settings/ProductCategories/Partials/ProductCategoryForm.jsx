import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function ProductCategoryForm({ parentOptions = [], record = null, relationKey = 'productCategory', onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        parent_id: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            parent_id: record?.parent_id ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route('settings.product-categories.update', record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route('settings.product-categories.store'), {
            preserveScroll: true,
            onSuccess: relationOnSuccess(onSuccess),
        });
    };

    return (
        <form id="product-category-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>
            <FormField label="Categoria pai">
                <Select
                    value={form.data.parent_id ?? ''}
                    onChange={(e) => form.setData('parent_id', e.target.value ? Number(e.target.value) : null)}
                    allowEmpty
                >
                    {parentOptions.map((opt) => (
                        <option key={opt.id} value={opt.id}>{opt.name}</option>
                    ))}
                </Select>
            </FormField>
            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}
            <FormActions formId="product-category-form" processing={form.processing} submitLabel={isEdit ? 'Salvar' : 'Adicionar'} onCancel={onCancel} />
        </form>
    );
}
