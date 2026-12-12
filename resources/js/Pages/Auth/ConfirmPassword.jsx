import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import AppShell from '@/Layouts/AppShell';
import { Head, Link, useForm } from '@inertiajs/react';

export default function ConfirmPassword() {
    const { data, setData, post, processing, errors, reset } = useForm({
        password: '',
    });

    const submit = (e) => {
        e.preventDefault();

        post(route('password.confirm'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <AppShell
            header={
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-800 dark:text-gray-100">
                            Confirmar senha
                        </h1>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Área protegida. Informe sua senha para continuar.
                        </p>
                    </div>
                    <Link
                        href={route('profile.edit')}
                        className="text-sm text-indigo-600 hover:text-indigo-500 dark:text-indigo-400"
                    >
                        Voltar ao perfil
                    </Link>
                </div>
            }
        >
            <Head title="Confirmar senha" />

            <div className="mx-auto max-w-md">
                <div className="rounded-lg bg-white p-6 shadow dark:bg-gray-900 dark:shadow-none dark:ring-1 dark:ring-gray-700">
                    <form onSubmit={submit} className="space-y-5">
                        <div>
                            <InputLabel htmlFor="password" value="Senha" />
                            <TextInput
                                id="password"
                                type="password"
                                name="password"
                                value={data.password}
                                className="mt-1.5 block w-full"
                                isFocused={true}
                                hasError={Boolean(errors.password)}
                                onChange={(e) => setData('password', e.target.value)}
                            />
                            <InputError message={errors.password} className="mt-2" />
                        </div>

                        <PrimaryButton disabled={processing}>Confirmar</PrimaryButton>
                    </form>
                </div>
            </div>
        </AppShell>
    );
}
