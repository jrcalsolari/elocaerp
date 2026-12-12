import FormActions from '@/Components/Form/FormActions';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useRef } from 'react';

export default function UpdatePasswordForm({ embedded = false, className = '' }) {
    const passwordInput = useRef(null);
    const currentPasswordInput = useRef(null);

    const form = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const updatePassword = (e) => {
        e.preventDefault();

        form.put(route('password.update'), {
            preserveScroll: true,
            onSuccess: () => form.reset(),
            onError: (errors) => {
                if (errors.password) {
                    form.reset('password', 'password_confirmation');
                    passwordInput.current?.focus();
                }

                if (errors.current_password) {
                    form.reset('current_password');
                    currentPasswordInput.current?.focus();
                }
            },
        });
    };

    return (
        <section className={className}>
            {!embedded && (
                <header className="mb-4">
                    <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">Alterar senha</h2>
                    <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        Use uma senha longa e aleatória para manter sua conta segura.
                    </p>
                </header>
            )}

            <form onSubmit={updatePassword} className="space-y-4">
                <FormField label="Senha atual" error={getFieldError(form.errors, 'current_password')}>
                    <TextInput
                        ref={currentPasswordInput}
                        type="password"
                        className="block w-full"
                        value={form.data.current_password}
                        onChange={(e) => form.setData('current_password', e.target.value)}
                        autoComplete="current-password"
                        hasError={Boolean(getFieldError(form.errors, 'current_password'))}
                    />
                </FormField>

                <FormField label="Nova senha" error={getFieldError(form.errors, 'password')}>
                    <TextInput
                        ref={passwordInput}
                        type="password"
                        className="block w-full"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        autoComplete="new-password"
                        hasError={Boolean(getFieldError(form.errors, 'password'))}
                    />
                </FormField>

                <FormField label="Confirmar nova senha" error={getFieldError(form.errors, 'password_confirmation')}>
                    <TextInput
                        type="password"
                        className="block w-full"
                        value={form.data.password_confirmation}
                        onChange={(e) => form.setData('password_confirmation', e.target.value)}
                        autoComplete="new-password"
                        hasError={Boolean(getFieldError(form.errors, 'password_confirmation'))}
                    />
                </FormField>

                <FormActions processing={form.processing} submitLabel="Salvar senha" />
            </form>
        </section>
    );
}
