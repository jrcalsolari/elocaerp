import AuthAlert from '@/Components/Auth/AuthAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, useForm } from '@inertiajs/react';

export default function MandatoryPasswordChange({ status }) {
    const form = useForm({
        password: '',
        password_confirmation: '',
    });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('mandatory-password.update'));
    };

    return (
        <GuestLayout title="Defina sua senha" subtitle="Por segurança, troque a senha provisória antes de continuar.">
            <Head title="Nova senha" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            <form onSubmit={submit} className="space-y-5">
                <div>
                    <InputLabel htmlFor="password" value="Nova senha" />
                    <TextInput
                        id="password"
                        type="password"
                        className="mt-1.5 block w-full"
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        hasError={Boolean(form.errors.password)}
                        autoFocus
                    />
                    <InputError message={form.errors.password} className="mt-2" />
                </div>
                <div>
                    <InputLabel htmlFor="password_confirmation" value="Confirmar senha" />
                    <TextInput
                        id="password_confirmation"
                        type="password"
                        className="mt-1.5 block w-full"
                        value={form.data.password_confirmation}
                        onChange={(e) => form.setData('password_confirmation', e.target.value)}
                    />
                </div>
                <PrimaryButton className="w-full justify-center" disabled={form.processing}>
                    Salvar e continuar
                </PrimaryButton>
            </form>
        </GuestLayout>
    );
}
