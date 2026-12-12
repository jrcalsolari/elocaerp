import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function ConstrutorPageCreateForm({ initialName = '', onCancel }) {
    const form = useForm({ name: initialName });

    useEffect(() => {
        form.setData('name', initialName);
        form.clearErrors();
    }, [initialName]);

    const submit = (event) => {
        event.preventDefault();

        form.post(route('construtor.pages.create'), {
            preserveScroll: true,
        });
    };

    return (
        <form id="construtor-page-create-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome da tela" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                    autoFocus
                    placeholder="Ex.: Contratos vencendo"
                />
            </FormField>

            <p className="text-sm text-gray-500 dark:text-gray-400">
                Depois de criar, o studio abre para você descrever o layout e os dados da tela com a IA.
            </p>

            <FormActions
                formId="construtor-page-create-form"
                processing={form.processing}
                onCancel={onCancel}
                submitLabel="Criar e abrir studio"
            />
        </form>
    );
}
