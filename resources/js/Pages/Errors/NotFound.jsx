import AuthShell from '@/Components/Auth/AuthShell';
import { Head, Link, usePage } from '@inertiajs/react';

export default function NotFound() {
    const user = usePage().props.auth?.user;

    if (user) {
        return (
            <div className="mx-auto max-w-lg px-4 py-16 text-center">
                <Head title="Página não encontrada" />
                <h1 className="text-2xl font-bold tracking-tight text-gray-900 dark:text-gray-100">
                    Página não encontrada
                </h1>
                <p className="mt-3 text-sm leading-relaxed text-gray-600 dark:text-gray-300">
                    Esse endereço não existe ou o cadastro público não está disponível.
                </p>
                <Link
                    href={route('dashboard')}
                    className="mt-6 inline-flex text-sm font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                >
                    Voltar ao cockpit
                </Link>
            </div>
        );
    }

    return (
        <AuthShell
            title="Página não encontrada"
            subtitle="Esse endereço não existe ou o cadastro público não está disponível. Entre pelo login da sua empresa."
            footer={
                <Link
                    href={route('login')}
                    className="text-sm font-medium text-indigo-200 hover:text-white"
                >
                    Entrar
                </Link>
            }
        >
            <Head title="Página não encontrada" />
        </AuthShell>
    );
}
