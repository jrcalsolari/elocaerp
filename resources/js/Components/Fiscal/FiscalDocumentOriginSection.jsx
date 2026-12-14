import StatusBadge from '@/Components/StatusBadge';
import SecondaryButton from '@/Components/SecondaryButton';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import { useFiscalDocumentActions } from '@/hooks/useFiscalDocumentActions';
import { fiscalDocumentStatusLabels, fiscalDocumentStatusTones, fiscalDocumentTypeLabels } from '@/config/constants';
import { formatDate } from '@/utils/datetime';
import { formatMoney } from '@/utils/money';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { ShowDetailField, ShowFieldGrid, ShowSection } from '@/Components/RecordShow';
import OpenFiscalRejectionAiButton from '@/Components/Ai/OpenFiscalRejectionAiButton';
import { withoutSaleDuplicateFiscalActions } from '@/utils/saleFiscalMenu';

export default function FiscalDocumentOriginSection({
    fiscalDocument,
    title = 'Documento fiscal',
    onReload,
    /** true na venda: DANFE/impressão fiscal ficam no hero (rotas da venda). */
    saleContext = false,
}) {
    const { buildMenuItems } = useFiscalDocumentActions({ onSuccess: onReload });

    if (!fiscalDocument?.id) {
        return null;
    }

    const menuItems = saleContext
        ? withoutSaleDuplicateFiscalActions(buildMenuItems(fiscalDocument))
        : buildMenuItems(fiscalDocument);

    const openMonitor = () => {
        queueWorkspaceModal({
            routeName: 'fiscal.documents.index',
            type: 'show-fiscal',
            recordId: fiscalDocument.id,
        });
        router.visit(workspacePathname(route('fiscal.documents.index')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    return (
        <ShowSection
            title={title}
            icon="file-invoice"
            action={(
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <OpenFiscalRejectionAiButton
                        fiscalDocument={fiscalDocument}
                        commercialDocumentId={fiscalDocument.commercial_document_id}
                        onReload={onReload}
                    />
                    <SecondaryButton type="button" icon="arrow-up-right-from-square" className="!px-3 !py-1.5 rounded-lg" onClick={openMonitor}>
                        Monitor fiscal
                    </SecondaryButton>
                    {menuItems.length > 0 && (
                        <TableRowActionsMenu items={menuItems} />
                    )}
                </div>
            )}
        >
            <ShowFieldGrid columns={4}>
                <ShowDetailField label="Tipo" value={fiscalDocumentTypeLabels[fiscalDocument.type] ?? fiscalDocument.type} />
                <ShowDetailField
                    label="Situação"
                    value={(
                        <StatusBadge
                            entityType="fiscal_document"
                            value={fiscalDocument.status}
                            labels={fiscalDocumentStatusLabels}
                            tones={fiscalDocumentStatusTones}
                        />
                    )}
                />
                <ShowDetailField label="Número" value={fiscalDocument.number} />
                <ShowDetailField label="Emissão" value={formatDate(fiscalDocument.issue_date)} />
                <ShowDetailField label="Total" value={formatMoney(fiscalDocument.total)} emphasize />
                {/* QA2-X-020 (RN-FAT-04): nota rejeitada mostra o código e o motivo da SEFAZ (cStat/xMotivo). */}
                {['rejected', 'denied'].includes(fiscalDocument.status) && (fiscalDocument.status_code || fiscalDocument.status_message) && (
                    <ShowDetailField
                        label="Motivo da rejeição"
                        value={[fiscalDocument.status_code, fiscalDocument.status_message].filter(Boolean).join(' — ')}
                        span="full"
                    />
                )}
                {fiscalDocument.access_key && (
                    <ShowDetailField label="Chave de acesso" value={fiscalDocument.access_key} mono span="full" />
                )}
            </ShowFieldGrid>
        </ShowSection>
    );
}
