import AppShell from '@/Layouts/AppShell';
import EmptyState from '@/Components/EmptyState';
import DangerButton from '@/Components/DangerButton';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { useConfirm } from '@/Components/ConfirmDialog';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { formatDateTime } from '@/utils/datetime';

const ABILITY_LABELS = {
    '*': 'Acesso total',
    api: 'Acesso à API',
};

function formatAbilities(abilities) {
    return (abilities ?? ['api'])
        .map((ability) => ABILITY_LABELS[ability] ?? ability)
        .join(', ');
}

export default function ApiTokens({ tokens = [], newToken = null }) {
    const [copied, setCopied] = useState(false);
    const confirm = useConfirm();
    const form = useForm({ name: '' });

    const copyToken = async () => {
        if (!newToken) {
            return;
        }

        try {
            await navigator.clipboard.writeText(newToken);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const submit = (event) => {
        event.preventDefault();
        form.post(route('profile.api-tokens.store'), {
            preserveScroll: true,
            onSuccess: () => form.reset('name'),
        });
    };

    const revoke = async (tokenId) => {
        const accepted = await confirm({
            title: 'Revogar este token?',
            message: 'Integrações que o utilizam deixarão de funcionar imediatamente.',
            confirmLabel: 'Revogar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        form.delete(route('profile.api-tokens.destroy', tokenId), {
            preserveScroll: true,
        });
    };

    return (
        <AppShell
            header={
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-xl font-semibold text-gray-800 dark:text-gray-100">Tokens da API</h1>
                        <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">
                            Tokens de acesso para scripts e integrações internas.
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
            <Head title="Tokens da API" />

            <div className="mx-auto max-w-3xl space-y-6">
                {newToken && (
                    <div className="rounded-lg border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-950/40">
                        <h2 className="text-sm font-semibold text-amber-900 dark:text-amber-100">
                            Copie o token agora — ele não será exibido novamente
                        </h2>
                        <code className="mt-2 block break-all rounded bg-white px-3 py-2 text-sm text-gray-800 dark:bg-gray-900 dark:text-gray-100">
                            {newToken}
                        </code>
                        <div className="mt-3">
                            <SecondaryButton type="button" onClick={copyToken}>
                                {copied ? 'Copiado!' : 'Copiar token'}
                            </SecondaryButton>
                        </div>
                    </div>
                )}

                <div className="rounded-lg bg-white p-6 shadow dark:bg-gray-900 dark:shadow-none dark:ring-1 dark:ring-gray-700">
                    <header className="mb-4">
                        <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">Novo token</h2>
                        <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            Dê um nome descritivo (ex.: script de importação, aplicativo interno).
                        </p>
                    </header>

                    <form onSubmit={submit} className="space-y-4">
                        <div>
                            <InputLabel htmlFor="name" value="Nome do token" />
                            <TextInput
                                id="name"
                                className="mt-1 block w-full"
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                required
                                placeholder="Meu integrador"
                            />
                            <InputError message={form.errors.name} className="mt-2" />
                        </div>

                        <PrimaryButton disabled={form.processing}>Gerar token</PrimaryButton>
                    </form>
                </div>

                <div className="rounded-lg bg-white p-6 shadow dark:bg-gray-900 dark:shadow-none dark:ring-1 dark:ring-gray-700">
                    <header className="mb-4">
                        <h2 className="text-lg font-medium text-gray-900 dark:text-gray-100">Tokens ativos</h2>
                        <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                            Nas chamadas da API v1, envie o cabeçalho{' '}
                            <code className="text-xs">Authorization: Bearer {'{token}'}</code>.
                        </p>
                    </header>

                    {tokens.length === 0 ? (
                        <EmptyState
                            icon="key"
                            title="Nenhum token criado"
                            message="Gere um token acima para integrar scripts e aplicações internas à API."
                        />
                    ) : (
                        <ul className="divide-y divide-gray-200 dark:divide-gray-700">
                            {tokens.map((token) => (
                                <li key={token.id} className="flex flex-wrap items-start justify-between gap-4 py-4">
                                    <div>
                                        <p className="font-medium text-gray-900 dark:text-gray-100">{token.name}</p>
                                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Criado em {formatDateTime(token.created_at)}
                                            {token.last_used_at
                                                ? ` · Último uso ${formatDateTime(token.last_used_at)}`
                                                : ' · Nunca usado'}
                                        </p>
                                        <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                            Permissões: {formatAbilities(token.abilities)}
                                        </p>
                                    </div>
                                    <DangerButton
                                        type="button"
                                        onClick={() => revoke(token.id)}
                                        disabled={form.processing}
                                    >
                                        Revogar
                                    </DangerButton>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            </div>
        </AppShell>
    );
}
