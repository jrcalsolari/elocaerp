import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import { NOTIFY_AUDIENCES } from '@/config/flowNodeCatalog';

const CHANNEL_OPTIONS = [
    { value: 'in_app', label: 'In-app (sininho)' },
    { value: 'email', label: 'E-mail' },
];

function toggleChannel(channels, channel) {
    const set = new Set(channels ?? []);
    if (set.has(channel)) {
        set.delete(channel);
    } else {
        set.add(channel);
    }

    return [...set];
}

export default function AgentObserveDeliveryFields({ delivery, onChange, errors = {} }) {
    const enabled = Boolean(delivery?.enabled);
    const audience = delivery?.audience ?? 'team';
    const channels = Array.isArray(delivery?.channels) ? delivery.channels : [];

    return (
        <div className="space-y-4 rounded-lg border border-gray-200 bg-gray-50/80 p-4 dark:border-gray-700 dark:bg-gray-900/40">
            <div>
                <p className="text-sm font-semibold text-gray-900 dark:text-white">Entregar resumo</p>
                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                    Destinatários são usuários com papel inscrito no evento &quot;Resumo de agente&quot; em Configurações →
                    Notificações.
                </p>
            </div>

            <ToggleSwitch
                checked={enabled}
                onChange={(v) => onChange({ ...delivery, enabled: v, audience, channels: channels.length ? channels : ['in_app'] })}
                label={enabled ? 'Entrega ligada' : 'Entrega desligada'}
            />

            {enabled && (
                <div className="space-y-4 border-t border-gray-200 pt-4 dark:border-gray-700">
                    <div>
                        <InputLabel value="Audiência" />
                        <select
                            className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900"
                            value={audience}
                            onChange={(e) => onChange({ ...delivery, enabled: true, audience: e.target.value, channels })}
                        >
                            {NOTIFY_AUDIENCES.map((opt) => (
                                <option key={opt.value} value={opt.value}>
                                    {opt.label}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <InputLabel value="Canais" />
                        <div className="mt-2 flex flex-col gap-2">
                            {CHANNEL_OPTIONS.map((opt) => (
                                <label key={opt.value} className="flex items-center gap-2 text-sm text-gray-800 dark:text-gray-200">
                                    <input
                                        type="checkbox"
                                        className="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 dark:border-gray-600"
                                        checked={channels.includes(opt.value)}
                                        onChange={() =>
                                            onChange({
                                                ...delivery,
                                                enabled: true,
                                                audience,
                                                channels: toggleChannel(channels, opt.value),
                                            })
                                        }
                                    />
                                    {opt.label}
                                </label>
                            ))}
                        </div>
                        <InputError message={errors['observe_delivery.channels']} className="mt-1" />
                    </div>
                </div>
            )}
        </div>
    );
}