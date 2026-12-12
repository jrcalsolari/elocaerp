import AuthAlert from '@/Components/Auth/AuthAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, useForm } from '@inertiajs/react';

export default function MfaEmailEnroll({ status }) {
    const sendForm = useForm({});
    const confirmForm = useForm({ code: '' });

    return (
        <GuestLayout title="Confirmar e-mail" subtitle="Enviamos um código para seu e-mail. Informe-o abaixo para ativar o MFA.">
            <Head title="MFA por e-mail" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            <div className="space-y-4">
                <PrimaryButton
                    type="button"
                    className="w-full justify-center"
                    disabled={sendForm.processing}
                    onClick={() => sendForm.post(route('mfa.email-enroll.send'))}
                >
                    Enviar código
                </PrimaryButton>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        confirmForm.post(route('mfa.email-enroll.confirm'));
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
                            inputMode="numeric"
                        />
                        <InputError message={confirmForm.errors.code} className="mt-2" />
                    </div>
                    <PrimaryButton className="w-full justify-center" disabled={confirmForm.processing}>
                        Confirmar
                    </PrimaryButton>
                </form>
            </div>
        </GuestLayout>
    );
}
