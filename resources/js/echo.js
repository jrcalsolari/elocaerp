import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const key = import.meta.env.VITE_PUSHER_APP_KEY;
const host = (import.meta.env.VITE_PUSHER_HOST ?? '').trim();
const port = import.meta.env.VITE_PUSHER_PORT ?? 6001;
const scheme = import.meta.env.VITE_PUSHER_SCHEME ?? 'https';
const cluster = import.meta.env.VITE_PUSHER_APP_CLUSTER ?? 'mt1';

let echoInstance = null;

export function getEcho() {
    if (!key) {
        return null;
    }

    if (!echoInstance) {
        // Host preenchido = Soketi (ou outro servidor compatível).
        // Host vazio = Pusher.com: o cliente abre wss://ws-{cluster}.pusher.com.
        // Não usar PUSHER_HOST aqui — api-{cluster}.pusher.com é só a API REST do PHP.
        const customHost = host !== ''
            ? {
                wsHost: host,
                wsPort: port,
                wssPort: port,
                disableStats: true,
                enabledTransports: ['ws', 'wss'],
            }
            : {};

        echoInstance = new Echo({
            broadcaster: 'pusher',
            key,
            cluster,
            forceTLS: scheme === 'https',
            ...customHost,
            authorizer: (channel) => ({
                authorize: (socketId, callback) => {
                    window.axios
                        .post('/broadcasting/auth', {
                            socket_id: socketId,
                            channel_name: channel.name,
                        })
                        .then((response) => callback(false, response.data))
                        .catch((error) => callback(true, error));
                },
            }),
        });
    }

    return echoInstance;
}

export function destroyEcho() {
    if (echoInstance) {
        echoInstance.disconnect();
        echoInstance = null;
    }
}
