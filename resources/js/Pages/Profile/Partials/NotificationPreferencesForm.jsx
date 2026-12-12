import FormActions from '@/Components/Form/FormActions';
import { ToggleOption } from '@/Components/Form/ToggleGroup';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export default function NotificationPreferencesForm({ preferences = [], embedded = false }) {
    const form = useForm({
        muted_event_keys: preferences.filter((item) => item.muted).map((item) => item.key),
    });

    useEffect(() => {
        form.setData(
            'muted_event_keys',
            preferences.filter((item) => item.muted).map((item) => item.key),
        );
        form.clearErrors();
    }, [preferences]);

    if (!preferences.length) {
        return (
            <p className="text-sm text-gray-600 dark:text-gray-400">
                Nenhum aviso configurado no seu perfil nesta empresa.
            </p>
        );
    }

    const setMuted = (key, muted) => {
        const keys = form.data.muted_event_keys;
        const has = keys.includes(key);

        if (muted && !has) {
            form.setData('muted_event_keys', [...keys, key]);
            return;
        }

        if (!muted && has) {
            form.setData(
                'muted_event_keys',
                keys.filter((item) => item !== key),
            );
        }
    };

    const submit = (event) => {
        event.preventDefault();
        form.patch(route('profile.notification-preferences.update'), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-4">
            {!embedded ? (
                <p className="text-sm text-gray-600 dark:text-gray-400">
                    Marque os avisos que você não deseja receber nesta empresa.
                </p>
            ) : null}
            <div className="space-y-4">
                {preferences.map((item) => {
                    const muted = form.data.muted_event_keys.includes(item.key);

                    return (
                        <div
                            key={item.key}
                            className="rounded-lg border border-gray-100 p-4 dark:border-gray-800"
                        >
                            <p className="font-medium text-gray-900 dark:text-gray-100">{item.label}</p>
                            {item.description ? (
                                <p className="mt-1 text-sm text-gray-500 dark:text-gray-400">{item.description}</p>
                            ) : null}
                            <div className="mt-3 max-w-md">
                                <ToggleOption
                                    label="Silenciar in-app"
                                    description="Desligado = você recebe quando o perfil permitir."
                                    checked={muted}
                                    onChange={(checked) => setMuted(item.key, checked)}
                                />
                            </div>
                        </div>
                    );
                })}
            </div>
            <FormActions processing={form.processing} submitLabel="Salvar preferências" />
        </form>
    );
}
