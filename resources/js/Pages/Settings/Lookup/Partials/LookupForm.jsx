import FormActions from '@/Components/Form/FormActions';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { applyRelationTransform, relationOnSuccess } from '@/utils/relationSubmit';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

function initialValueForField(field, record) {
    if (field.type === 'boolean') {
        return record?.[field.key] ?? false;
    }

    return record?.[field.key] ?? '';
}

function buildInitialData(fields, record) {
    const data = Object.fromEntries(fields.map((field) => [field.key, initialValueForField(field, record)]));
    data.active = record?.active ?? true;

    return data;
}

export default function LookupForm({ fields, routes, record = null, relationKey = null, onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);
    const initialData = buildInitialData(fields, record);

    const form = useForm({ ...initialData });

    useEffect(() => {
        form.setData(buildInitialData(fields, record));
        form.clearErrors();
    }, [record?.id]);

    const submit = (e) => {
        e.preventDefault();
        applyRelationTransform(form, relationKey);

        if (isEdit) {
            form.put(route(routes.update, record.id), {
                preserveScroll: true,
                onSuccess: relationOnSuccess(onSuccess),
            });
            return;
        }

        form.post(route(routes.store), {
            preserveScroll: true,
            onSuccess: (page) => {
                form.reset(...Object.keys(initialData));
                form.setData(buildInitialData(fields, null));
                relationOnSuccess(onSuccess)(page);
            },
        });
    };

    return (
        <form id="lookup-form" onSubmit={submit} className="space-y-4">
            {fields.map((f) => (
                f.type === 'boolean' ? (
                    <FormField key={f.key} error={getFieldError(form.errors, f.key)}>
                        <ToggleSwitch
                            label={f.label}
                            checked={Boolean(form.data[f.key])}
                            onChange={(checked) => form.setData(f.key, checked)}
                        />
                    </FormField>
                ) : (
                    <FormField
                        key={f.key}
                        label={f.label}
                        required={f.required && !isEdit}
                        error={getFieldError(form.errors, f.key)}
                    >
                        <TextInput
                            className="block w-full"
                            value={form.data[f.key]}
                            onChange={(e) => form.setData(f.key, e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, f.key))}
                        />
                    </FormField>
                )
            ))}

            {isEdit && (
                <ToggleSwitch
                    label="Ativo"
                    checked={Boolean(form.data.active)}
                    onChange={(checked) => form.setData('active', checked)}
                />
            )}

            <FormActions
                formId="lookup-form"
                processing={form.processing}
                submitLabel={isEdit ? 'Salvar' : `Adicionar`}
                onCancel={onCancel}
            />
        </form>
    );
}
