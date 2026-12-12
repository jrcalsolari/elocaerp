import AuthAlert from '@/Components/Auth/AuthAlert';
import Checkbox from '@/Components/Checkbox';
import Icon from '@/Components/Icon';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

function isRequiredError(message) {
    return typeof message === 'string' && /é obrigatório/i.test(message);
}

export default function Login({ status, canResetPassword }) {
    const [passwordVisible, setPasswordVisible] = useState(false);
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const updateField = (field) => (e) => {
        setData(field, e.target.value);
        if (isRequiredError(errors[field])) {
            clearErrors(field);
        }
    };

    const submit = (e) => {
        e.preventDefault();

        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <GuestLayout
            title="Bem-vindo de volta"
            subtitle="Entre com suas credenciais para acessar o cockpit da sua empresa."
        >
            <Head title="Entrar" />

            {status && <AuthAlert>{status}</AuthAlert>}

            <form onSubmit={submit} className="space-y-5">
                <div>
                    <InputLabel htmlFor="email" value="E-mail" />
                    <TextInput
                        id="email"
                        type="email"
                        name="email"
                        value={data.email}
                        className="mt-1.5 block w-full"
                        autoComplete="username"
                        isFocused={true}
                        hasError={Boolean(errors.email)}
                        aria-describedby={errors.email ? 'login-email-error' : undefined}
                        onChange={updateField('email')}
                    />
                    <InputError id="login-email-error" message={errors.email} className="mt-2" />
                </div>

                <div>
                    <InputLabel htmlFor="password" value="Senha" />
                    <div className="relative mt-1.5">
                        <TextInput
                            id="password"
                            type={passwordVisible ? 'text' : 'password'}
                            name="password"
                            value={data.password}
                            className="block w-full pr-11"
                            autoComplete="current-password"
                            hasError={Boolean(errors.password)}
                            aria-describedby={errors.password ? 'login-password-error' : undefined}
                            onChange={updateField('password')}
                        />
                        <button
                            type="button"
                            className="auth-password-toggle absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-lg"
                            aria-controls="password"
                            aria-pressed={passwordVisible}
                            aria-label={passwordVisible ? 'Ocultar senha' : 'Mostrar senha'}
                            onClick={() => setPasswordVisible((visible) => !visible)}
                        >
                            <Icon name={passwordVisible ? 'eye-slash' : 'eye'} className="text-sm" />
                        </button>
                    </div>
                    <InputError id="login-password-error" message={errors.password} className="mt-2" />
                </div>

                <div className="flex items-center justify-between gap-4">
                    <label className="flex items-center gap-2">
                        <Checkbox
                            name="remember"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                        />
                        <span className="text-sm text-gray-600 dark:text-gray-300">Manter conectado</span>
                    </label>

                    {canResetPassword && (
                        <Link
                            href={route('password.request')}
                            className="text-sm font-medium text-indigo-600 transition hover:text-indigo-500 dark:text-indigo-400 dark:hover:text-indigo-300"
                        >
                            Esqueci minha senha
                        </Link>
                    )}
                </div>

                <PrimaryButton className="w-full justify-center py-2.5" disabled={processing}>
                    Entrar
                </PrimaryButton>
            </form>
        </GuestLayout>
    );
}