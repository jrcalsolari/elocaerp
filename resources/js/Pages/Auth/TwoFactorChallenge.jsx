import AuthAlert from '@/Components/Auth/AuthAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';

export default function TwoFactorChallenge({ status }) {
    const [useRecovery, setUseRecovery] = useState(false);
    const form = useForm({
        code: '',
        recovery_code: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('two-factor.login.store'));
    };

    return (
        <GuestLayout title="Verificação em duas etapas" subtitle="Informe o código do aplicativo autenticador ou um código de recuperação.">
            <Head title="Verificação MFA" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            <form onSubmit={submit} className="space-y-4">
                {!useRecovery ? (
                    <div>
                        <InputLabel htmlFor="code" value="Código de 6 dígitos" />
                        <TextInput
                            id="code"
                            className="mt-1.5 block w-full tracking-widest"
                            value={form.data.code}
                            onChange={(e) => form.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                            hasError={Boolean(form.errors.code)}
                            autoFocus
                            inputMode="numeric"
                        />
                        <InputError message={form.errors.code} className="mt-2" />
                    </div>
                ) : (
                    <div>
                        <InputLabel htmlFor="recovery_code" value="Código de recuperação" />
                        <TextInput
                            id="recovery_code"
                            className="mt-1.5 block w-full"
                            value={form.data.recovery_code}
                            onChange={(e) => form.setData('recovery_code', e.target.value)}
                            hasError={Boolean(form.errors.recovery_code)}
                            autoFocus
                        />
                        <InputError message={form.errors.recovery_code} className="mt-2" />
                    </div>
                )}
                <PrimaryButton className="w-full justify-center" disabled={form.processing}>
                    Verificar
                </PrimaryButton>
                <button
                    type="button"
                    className="w-full text-center text-sm text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                    onClick={() => setUseRecovery((v) => !v)}
                >
                    {useRecovery ? 'Usar código do aplicativo' : 'Usar código de recuperação'}
                </button>
            </form>
        </GuestLayout>
    );
}
