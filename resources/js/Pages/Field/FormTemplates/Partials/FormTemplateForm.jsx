import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormLayout from '@/Components/Form/FormLayout';
import TextInput from '@/Components/TextInput';
import FormTemplateSchemaEditor, {
    editorFieldsToSchema,
    schemaToEditorFields,
} from '@/Pages/Field/FormTemplates/Partials/FormTemplateSchemaEditor';
import { useForm } from '@inertiajs/react';
import { useId, useState } from 'react';

export default function FormTemplateForm({ record, onSuccess, onCancel }) {
    const formId = useId();
    const [fields, setFields] = useState(() => schemaToEditorFields(record?.schema));
    const [fieldsError, setFieldsError] = useState(null);

    const form = useForm({
        name: record?.name ?? '',
    });

    const submit = (event) => {
        event.preventDefault();
        setFieldsError(null);

        if (fields.length === 0) {
            setFieldsError('Adicione pelo menos uma pergunta.');
            return;
        }

        const emptyLabel = fields.some((f) => !f.label.trim());
        if (emptyLabel) {
            setFieldsError('Preencha o enunciado de todas as perguntas.');
            return;
        }

        const schema = editorFieldsToSchema(fields);
        const payload = { name: form.data.name, schema };

        if (record?.id) {
            form.transform(() => payload).put(route('field.form-templates.update', record.id), { onSuccess });
            return;
        }
        form.transform(() => payload).post(route('field.form-templates.store'), { onSuccess });
    };

    return (
        <form id={formId} onSubmit={submit}>
            <FormLayout className="space-y-4 p-4">
                <FormGrid>
                    <FormField label="Nome do formulário" htmlFor="name" span={12}>
                        <TextInput
                            id="name"
                            className="block w-full"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Ex.: Checklist de instalação"
                            required
                        />
                    </FormField>
                </FormGrid>

                <FormTemplateSchemaEditor fields={fields} onChange={setFields} error={fieldsError ?? form.errors.schema} />

                <FormActions formId={formId} processing={form.processing} submitLabel="Salvar" onCancel={onCancel} />
            </FormLayout>
        </form>
    );
}
