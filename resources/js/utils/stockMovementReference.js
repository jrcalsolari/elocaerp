import { router } from '@inertiajs/react';
import { openCommercialDocument } from '@/utils/commercialDocumentLink';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';

/**
 * Abre o registro de origem de uma movimentação de estoque (documento ou movimento operacional).
 */
export function openStockMovementReference(link, visitOptions = {}) {
    if (!link) {
        return;
    }

    if (link.document) {
        openCommercialDocument(link.document, visitOptions);

        return;
    }

    if (!link.route_name || !link.record_id || typeof route !== 'function') {
        return;
    }

    queueWorkspaceModal({
        routeName: link.route_name,
        type: link.modal || 'show',
        recordId: link.record_id,
    });

    try {
        router.visit(workspacePathname(route(link.route_name)), {
            preserveState: true,
            preserveScroll: true,
            ...visitOptions,
        });
    } catch {
        // Rota indisponível no build atual — ignora.
    }
}
