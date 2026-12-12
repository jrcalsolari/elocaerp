import AuthAlert from '@/Components/Auth/AuthAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function MfaEmailChallenge({ status }) {
    const sendForm = useForm({});
    const confirmForm = useForm({ code: '' });

    useEffect(() => {
        sendForm.post(route('mfa.email-challenge.send'));
    }, []);

    return (
        <GuestLayout title="Verificação por e-mail" subtitle="Informe o código enviado para concluir o login.">
            <Head title="Verificação" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    confirmForm.post(route('mfa.email-challenge.confirm'));
                }}
                className="space-y-4"
            >
                <div>
                    <InputLabel htmlFor="code" value="Código de 6 dígitos" />
                    <TextInput
                        id="code"
                        className="mt-1.5 block w-full tracking-widest"
                        value={confirmForm.data.code}
                        onChange={(e) => confirmForm.setData('code', e.target.value.replace(/\D/g, '').slice(0, 6))}
                        hasError={Boolean(confirmForm.errors.code)}
                        autoFocus
                        inputMode="numeric"
                    />
                    <InputError message={confirmForm.errors.code} className="mt-2" />
                </div>
                <PrimaryButton className="w-full justify-center" disabled={confirmForm.processing}>
                    Verificar
                </PrimaryButton>
                <button
                    type="button"
                    className="w-full text-center text-sm text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                    onClick={() => sendForm.post(route('mfa.email-challenge.send'))}
                >
                    Reenviar código
                </button>
            </form>
        </GuestLayout>
    );
}
