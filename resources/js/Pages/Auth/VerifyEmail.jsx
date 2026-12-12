import AuthAlert from '@/Components/Auth/AuthAlert';
import PrimaryButton from '@/Components/PrimaryButton';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function VerifyEmail({ status }) {
    const { post, processing } = useForm({});

    const submit = (e) => {
        e.preventDefault();

        post(route('verification.send'));
    };

    return (
        <GuestLayout
            title="Confirme seu e-mail"
            subtitle="Antes de continuar, verifique sua caixa de entrada e clique no link de confirmação que enviamos."
        >
            <Head title="Verificar e-mail" />

            {status === 'verification-link-sent' && (
                <AuthAlert>
                    Um novo link de verificação foi enviado para o e-mail cadastrado.
                </AuthAlert>
            )}

            <form onSubmit={submit} className="space-y-5">
                <PrimaryButton className="w-full justify-center py-2.5" disabled={processing}>
                    Reenviar e-mail de verificação
                </PrimaryButton>

                <div className="text-center">
                    <Link
                        href={route('logout')}
                        method="post"
                        as="button"
                        className="text-sm font-medium text-gray-500 transition hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200"
                    >
                        Sair da conta
                    </Link>
                </div>
            </form>
        </GuestLayout>
    );
}
