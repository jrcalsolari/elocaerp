import {
    createContext,
    useCallback,
    useContext,
    useEffect,
    useMemo,
    useRef,
    useState,
} from 'react';
import { usePage } from '@inertiajs/react';
import { destroyEcho, getEcho } from '@/echo';

const RealtimeContext = createContext(null);

export function RealtimeProvider({ children }) {
    const { realtime, auth } = usePage().props;
    const [connected, setConnected] = useState(false);
    const listenersRef = useRef(new Map());
    const channelRefCountsRef = useRef(new Map());

    useEffect(() => {
        if (!realtime?.enabled || !auth?.user) {
            return undefined;
        }

        const echo = getEcho();
        if (!echo) {
            return undefined;
        }

        const connector = echo.connector?.pusher;
        if (!connector) {
            return undefined;
        }

        const onConnected = () => setConnected(true);
        const onDisconnected = () => setConnected(false);

        connector.connection.bind('connected', onConnected);
        connector.connection.bind('disconnected', onDisconnected);

        if (connector.connection.state === 'connected') {
            setConnected(true);
        }

        return () => {
            connector.connection.unbind('connected', onConnected);
            connector.connection.unbind('disconnected', onDisconnected);
            listenersRef.current.forEach((unsub) => unsub());
            listenersRef.current.clear();
            channelRefCountsRef.current.clear();
            destroyEcho();
            setConnected(false);
        };
    }, [realtime?.enabled, auth?.user?.id]);

    const subscribePrivate = useCallback(
        (channelName, eventName, handler) => {
            const echo = getEcho();
            if (!echo || !realtime?.enabled) {
                return () => {};
            }

            const channel = echo.private(channelName);
            channel.listen(eventName, handler);

            const subscriptionKey = `${channelName}:${eventName}:${listenersRef.current.size}`;
            const currentCount = channelRefCountsRef.current.get(channelName) ?? 0;
            channelRefCountsRef.current.set(channelName, currentCount + 1);

            const unsub = () => {
                channel.stopListening(eventName, handler);
                listenersRef.current.delete(subscriptionKey);

                const remaining = (channelRefCountsRef.current.get(channelName) ?? 1) - 1;
                if (remaining <= 0) {
                    channelRefCountsRef.current.delete(channelName);
                    echo.leave(channelName);
                } else {
                    channelRefCountsRef.current.set(channelName, remaining);
                }
            };

            listenersRef.current.set(subscriptionKey, unsub);

            return unsub;
        },
        [realtime?.enabled],
    );

    const subscribeTenant = useCallback(
        (suffix, eventName, handler) => {
            if (!realtime?.tenantId) {
                return () => {};
            }

            return subscribePrivate(`tenant.${realtime.tenantId}.${suffix}`, eventName, handler);
        },
        [realtime?.tenantId, subscribePrivate],
    );

    const value = useMemo(
        () => ({
            connected,
            enabled: Boolean(realtime?.enabled),
            tenantId: realtime?.tenantId ?? null,
            subscribePrivate,
            subscribeTenant,
        }),
        [connected, realtime?.enabled, realtime?.tenantId, subscribePrivate, subscribeTenant],
    );

    return (
        <RealtimeContext.Provider value={value}>{children}</RealtimeContext.Provider>
    );
}

export function useRealtime() {
    const ctx = useContext(RealtimeContext);
    if (!ctx) {
        throw new Error('useRealtime must be used within RealtimeProvider');
    }

    return ctx;
}
