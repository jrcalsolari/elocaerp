import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { textareaClasses } from '@/config/formClasses';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';

const AUTH_OPTIONS = [
    { value: 'bearer', label: 'Token Bearer' },
    { value: 'header', label: 'Cabeçalho personalizado' },
];

export default function ConnectionForm({ onCancel, onSuccess }) {
    const form = useForm({
        name: '',
        description: '',
        base_url: '',
        auth_type: 'bearer',
        token: '',
        header_name: 'X-Api-Key',
        header_value: '',
        timeout_seconds: 15,
        allowed_operations: [
            {
                name: 'list',
                method: 'GET',
                path: '/',
                description: 'Listagem',
            },
        ],
    });

    const submit = (event) => {
        event.preventDefault();

        form.post(route('construtor.connections.store'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onSuccess?.();
            },
        });
    };

    return (
        <form id="construtor-connection-form" onSubmit={submit} className="space-y-4">
            <FormGrid>
                <FormField label="Nome" htmlFor="connection-name" required span={6} error={getFieldError(form.errors, 'name')}>
                    <TextInput
                        id="connection-name"
                        className="block w-full"
                        value={form.data.name}
                        onChange={(event) => form.setData('name', event.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'name'))}
                    />
                </FormField>
                <FormField
                    label="URL base"
                    htmlFor="connection-base-url"
                    required
                    span={6}
                    hint="Endereço da API (https://…). As credenciais ficam criptografadas no servidor."
                    error={getFieldError(form.errors, 'base_url')}
                >
                    <TextInput
                        id="connection-base-url"
                        type="url"
                        className="block w-full"
                        placeholder="https://api.exemplo.com"
                        value={form.data.base_url}
                        onChange={(event) => form.setData('base_url', event.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'base_url'))}
                    />
                </FormField>
                <FormField label="Descrição" htmlFor="connection-description" span={12} error={getFieldError(form.errors, 'description')}>
                    <textarea
                        id="connection-description"
                        rows={2}
                        value={form.data.description}
                        onChange={(event) => form.setData('description', event.target.value)}
                        className={textareaClasses}
                    />
                </FormField>
                <FormField label="Autenticação" htmlFor="connection-auth-type" span={6} error={getFieldError(form.errors, 'auth_type')}>
                    <Select
                        id="connection-auth-type"
                        value={form.data.auth_type}
                        onChange={(event) => form.setData('auth_type', event.target.value)}
                        options={AUTH_OPTIONS}
                    />
                </FormField>
                <FormField
                    label="Tempo limite (segundos)"
                    htmlFor="connection-timeout"
                    span={6}
                    hint="Entre 5 e 60 segundos. O Gestão Hub não testa a API ao salvar."
                    error={getFieldError(form.errors, 'timeout_seconds')}
                >
                    <TextInput
                        id="connection-timeout"
                        type="number"
                        min="5"
                        max="60"
                        className="block w-full"
                        value={form.data.timeout_seconds}
                        onChange={(event) => form.setData('timeout_seconds', Number(event.target.value))}
                    />
                </FormField>
                {form.data.auth_type === 'bearer' ? (
                    <FormField
                        label="Token"
                        htmlFor="connection-token"
                        span={12}
                        hint="O token não será exibido novamente após salvar."
                        error={getFieldError(form.errors, 'token')}
                    >
                        <TextInput
                            id="connection-token"
                            type="password"
                            autoComplete="new-password"
                            className="block w-full"
                            value={form.data.token}
                            onChange={(event) => form.setData('token', event.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'token'))}
                        />
                    </FormField>
                ) : (
                    <>
                        <FormField
                            label="Nome do cabeçalho"
                            htmlFor="connection-header-name"
                            span={6}
                            error={getFieldError(form.errors, 'header_name')}
                        >
                            <TextInput
                                id="connection-header-name"
                                className="block w-full"
                                value={form.data.header_name}
                                onChange={(event) => form.setData('header_name', event.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'header_name'))}
                            />
                        </FormField>
                        <FormField
                            label="Valor do cabeçalho"
                            htmlFor="connection-header-value"
                            span={6}
                            hint="O valor não será exibido novamente após salvar."
                            error={getFieldError(form.errors, 'header_value')}
                        >
                            <TextInput
                                id="connection-header-value"
                                type="password"
                                autoComplete="new-password"
                                className="block w-full"
                                value={form.data.header_value}
                                onChange={(event) => form.setData('header_value', event.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'header_value'))}
                            />
                        </FormField>
                    </>
                )}
            </FormGrid>

            <FormActions formId="construtor-connection-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
