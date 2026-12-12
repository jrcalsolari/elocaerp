import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function ContractTemplateForm({ record = null, onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        name: '',
        type: 'rental',
        content: '',
        active: true,
    });

    useEffect(() => {
        form.setData({
            name: record?.name ?? '',
            type: record?.type ?? 'rental',
            content: record?.content ?? '',
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('fiscal.contract-templates.update', record.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
            });
            return;
        }

        form.post(route('fiscal.contract-templates.store'), {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    return (
        <form id="contract-template-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>
            <FormField label="Tipo" error={getFieldError(form.errors, 'type')}>
                <Select value={form.data.type} onChange={(e) => form.setData('type', e.target.value)}>
                    <option value="rental">Locação</option>
                    <option value="service">Serviço</option>
                </Select>
            </FormField>
            <FormField label="Conteúdo" error={getFieldError(form.errors, 'content')}>
                <textarea
                    value={form.data.content}
                    onChange={(e) => form.setData('content', e.target.value)}
                    rows={isEdit ? 6 : 4}
                    className="mt-1 block w-full rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                />
            </FormField>
            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}
            <FormActions formId="contract-template-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
