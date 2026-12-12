import { useCallback } from 'react';
import { applyKanbanRecordUpdate } from '@/utils/applyKanbanRecordUpdate';
import { useTenantChannel } from '@/hooks/useTenantChannel';

/**
 * Escuta ListRecordUpdated e aplica patch local no board Kanban.
 */
export function useKanbanRealtime({
    enabled = false,
    entity = null,
    columns,
    setColumns,
    amountKey = null,
    tql = '',
    search = '',
    onFlash = null,
}) {
    const handleEvent = useCallback(
        (payload) => {
            if (!entity || !payload?.entities?.includes(entity)) {
                return;
            }

            const result = applyKanbanRecordUpdate({
                columns,
                payload,
                amountKey,
                tql,
                search,
            });

            if (result.columns !== columns) {
                setColumns(result.columns);
            }

            if (result.flashId && onFlash) {
                onFlash(result.flashId);
            }
        },
        [amountKey, columns, entity, onFlash, search, setColumns, tql],
    );

    useTenantChannel(enabled && entity ? 'lists' : null, '.list.record.updated', handleEvent);
}
