import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { Link, useForm, usePage } from '@inertiajs/react';

export default function UpdateProfileInformation({
    mustVerifyEmail,
    status,
    embedded = false,
    className = '',
}) {
    const user = usePage().props.auth.user;

    const form = useForm({
        name: user.name,
        email: user.email,
    });

    const submit = (e) => {
        e.preventDefault();
        form.patch(route('profile.update'), { preserveScroll: true });
    };

    return (
        <section className={className}>
            {!embedded && (
                <header className="mb-4">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">Dados do perfil</h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">Atualize seu nome e endereço de e-mail.</p>
                </header>
            )}

            <form onSubmit={submit} className="space-y-4">
                <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                    <TextInput
                        className="block w-full"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                        autoComplete="name"
                        hasError={Boolean(getFieldError(form.errors, 'name'))}
                    />
                </FormField>

                <FormField label="E-mail" required error={getFieldError(form.errors, 'email')}>
                    <TextInput
                        type="email"
                        className="block w-full"
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        required
                        autoComplete="username"
                        hasError={Boolean(getFieldError(form.errors, 'email'))}
                    />
                </FormField>

                {mustVerifyEmail && user.email_verified_at === null && (
                    <p className="text-sm text-gray-600 dark:text-gray-400">
                        Seu e-mail ainda não foi verificado.{' '}
                        <Link
                            href={route('verification.send')}
                            method="post"
                            as="button"
                            className="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                        >
                            Reenviar e-mail de verificação
                        </Link>
                    </p>
                )}

                {status === 'verification-link-sent' && (
                    <p className="text-sm font-medium text-green-600 dark:text-green-400">
                        Um novo link de verificação foi enviado para seu e-mail.
                    </p>
                )}

                <FormActions processing={form.processing} submitLabel="Salvar" />
            </form>
        </section>
    );
}
