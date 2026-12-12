import AuthAlert from '@/Components/Auth/AuthAlert';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import TextInput from '@/Components/TextInput';
import GuestLayout from '@/Layouts/GuestLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';

export default function MfaTotpEnroll({ confirmed = false, status }) {
    const [qrSvg, setQrSvg] = useState('');
    const [recoveryCodes, setRecoveryCodes] = useState([]);
    const enableForm = useForm({});
    const confirmForm = useForm({ code: '' });

    const loadQr = () => {
        fetch(route('two-factor.qr-code'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => r.json())
            .then((data) => setQrSvg(data.svg ?? ''));
    };

    const loadRecovery = () => {
        fetch(route('two-factor.recovery-codes'), { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
            .then((r) => r.json())
            .then((data) => setRecoveryCodes(Array.isArray(data) ? data : []));
    };

    useEffect(() => {
        if (confirmed) {
            loadRecovery();
            return;
        }

        router.post(route('two-factor.enable'), {}, {
            preserveScroll: true,
            onSuccess: () => loadQr(),
        });
    }, [confirmed]);

    return (
        <GuestLayout title="Aplicativo autenticador" subtitle="Escaneie o QR code e confirme com um código de 6 dígitos.">
            <Head title="MFA aplicativo" />
            {status ? <AuthAlert>{status}</AuthAlert> : null}
            {confirmed ? (
                <div className="space-y-4">
                    <p className="text-sm text-gray-600 dark:text-gray-300">Autenticação por aplicativo ativa.</p>
                    {recoveryCodes.length > 0 && (
                        <div className="rounded-lg border border-gray-200 p-4 text-sm dark:border-gray-700">
                            <p className="mb-2 font-medium">Códigos de recuperação</p>
                            <ul className="grid grid-cols-2 gap-2 font-mono text-xs">
                                {recoveryCodes.map((code) => (
                                    <li key={code}>{code}</li>
                                ))}
                            </ul>
                        </div>
                    )}
                    <PrimaryButton type="button" className="w-full justify-center" onClick={() => (window.location.href = route('dashboard'))}>
                        Ir para o cockpit
                    </PrimaryButton>
                </div>
            ) : (
                <div className="space-y-4">
                    {qrSvg ? (
                        <div className="flex justify-center rounded-lg bg-white p-4" dangerouslySetInnerHTML={{ __html: qrSvg }} />
                    ) : (
                        <p className="text-center text-sm text-gray-500">Gerando QR code…</p>
                    )}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            confirmForm.post(route('two-factor.confirm'), {
                                onSuccess: () => {
                                    loadRecovery();
                                },
                            });
                        }}
                        className="space-y-4"
                    >
                        <div>
                            <InputLabel htmlFor="code" value="Código do aplicativo" />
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
                            Confirmar e ativar
                        </PrimaryButton>
                    </form>
                </div>
            )}
        </GuestLayout>
    );
}
