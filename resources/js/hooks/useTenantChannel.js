import { useEffect, useRef } from 'react';
import { useRealtime } from '@/contexts/RealtimeContext';

/**
 * Escuta eventos realtime de um canal tenant-scoped.
 *
 * O handler fica numa ref: trocar a função a cada render não desinscreve/reinscreve o canal.
 *
 * @param {string} suffix — ex.: "cockpit", "notifications.{userId}"
 * @param {string} event — nome do evento (com ponto, ex.: ".cockpit.metrics.updated")
 * @param {(payload: object) => void} handler
 */
export function useTenantChannel(suffix, event, handler) {
    const { subscribeTenant, enabled } = useRealtime();
    const handlerRef = useRef(handler);

    useEffect(() => {
        handlerRef.current = handler;
    }, [handler]);

    useEffect(() => {
        if (!enabled || !suffix || !event) {
            return undefined;
        }

        return subscribeTenant(suffix, event, (payload) => handlerRef.current?.(payload));
    }, [enabled, suffix, event, subscribeTenant]);
}
