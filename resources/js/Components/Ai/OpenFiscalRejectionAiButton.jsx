import SecondaryButton from '@/Components/SecondaryButton';
import FiscalRejectionAiFlow from '@/Components/Ai/FiscalRejectionAiFlow';
import { useState } from 'react';

export default function OpenFiscalRejectionAiButton({
    fiscalDocument,
    commercialDocumentId = null,
    rejectionDetail = null,
    onBillResult = null,
    onReload = null,
    label = 'Analisar com IA',
    className = null,
}) {
    const [open, setOpen] = useState(false);

    if (! fiscalDocument?.id || fiscalDocument.status !== 'rejected') {
        return null;
    }

    const detail = rejectionDetail
        ?? (fiscalDocument.status_code
            ? `${fiscalDocument.status_code} — ${fiscalDocument.status_message ?? ''}`.trim()
            : fiscalDocument.status_message);

    return (
        <>
            <SecondaryButton
                type="button"
                icon="robot"
                className={className}
                onClick={() => setOpen(true)}
            >
                {label}
            </SecondaryButton>

            <FiscalRejectionAiFlow
                open={open}
                fiscalDocumentId={fiscalDocument.id}
                commercialDocumentId={commercialDocumentId ?? fiscalDocument.commercial_document_id}
                rejectionDetail={detail}
                onClose={() => setOpen(false)}
                onBillResult={onBillResult}
                onReload={onReload}
            />
        </>
    );
}
