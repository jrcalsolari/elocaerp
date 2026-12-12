import GuestLayout from '@/Layouts/GuestLayout';
import { Head, Link } from '@inertiajs/react';

export default function Register() {
    return (
        <GuestLayout
            title="Cadastro indisponível"
            subtitle="O cadastro público não está habilitado. Solicite acesso ao administrador da sua empresa."
            footer={
                <Link
                    href={route('login')}
                    className="text-sm font-medium text-indigo-200 hover:text-white"
                >
                    Entrar
                </Link>
            }
        >
            <Head title="Cadastro indisponível" />
        </GuestLayout>
    );
}
