import AuthAlert from '@/Components/Auth/AuthAlert';
import PrimaryButton from '@/Components/PrimaryButton';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, useForm } from '@inertiajs/react';

export default function MfaEnrollment({ methods = [], status }) {
    const form = useForm({ method: methods[0] ?? 'totp' });

    const submit = (e) => {
        e.preventDefault();
        form.post(route('mfa.enrollment.choose'));
    };

    return (
        <GuestLayout title="Autenticação em duas etapas" subtitle="Sua empresa exige um segundo fator. Escolha como deseja confirmar seu acesso.">
            <Head title="MFA" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            <form onSubmit={submit} className="space-y-4">
                {methods.includes('totp') && (
                    <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <input
                            type="radio"
                            name="method"
                            value="totp"
                            checked={form.data.method === 'totp'}
                            onChange={() => form.setData('method', 'totp')}
                            className="mt-1"
                        />
                        <span>
                            <span className="block font-medium">Aplicativo autenticador</span>
                            <span className="text-sm text-gray-600 dark:text-gray-400">Google Authenticator ou similar</span>
                        </span>
                    </label>
                )}
                {methods.includes('email') && (
                    <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                        <input
                            type="radio"
                            name="method"
                            value="email"
                            checked={form.data.method === 'email'}
                            onChange={() => form.setData('method', 'email')}
                            className="mt-1"
                        />
                        <span>
                            <span className="block font-medium">Código por e-mail</span>
                            <span className="text-sm text-gray-600 dark:text-gray-400">Receba um código a cada login</span>
                        </span>
                    </label>
                )}
                <PrimaryButton className="w-full justify-center" disabled={form.processing}>
                    Continuar
                </PrimaryButton>
            </form>
        </GuestLayout>
    );
}
