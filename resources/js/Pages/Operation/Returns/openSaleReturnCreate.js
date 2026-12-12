import { router } from '@inertiajs/react';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';

/** Abre o overlay de nova devolução na listagem, sem virar aba e sem query na URL. */
export function openSaleReturnCreate(saleId = null) {
    queueWorkspaceModal({
        routeName: 'operation.returns.index',
        type: 'create',
        reloadOnly: ['modalProps', 'createFormProps'],
        data: saleId ? { source_sale_id: saleId } : null,
    });

    router.visit(workspacePathname(route('operation.returns.index')), {
        preserveState: true,
        preserveScroll: true,
    });
}
