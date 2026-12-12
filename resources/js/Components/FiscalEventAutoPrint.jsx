import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

/**
 * Abre o PDF do evento fiscal (CC-e / cancelamento) quando o backend envia flash após autorização SEFAZ.
 */
export default function FiscalEventAutoPrint() {
    const { flash } = usePage().props;
    const { open } = usePrintPreview();
    const handledKeyRef = useRef(null);

    useEffect(() => {
        const payload = flash?.fiscal_event_print;

        if (!payload?.fiscalDocument || !payload?.event) {
            return;
        }

        const key = `${payload.fiscalDocument}:${payload.event}`;

        if (handledKeyRef.current === key) {
            return;
        }

        handledKeyRef.current = key;

        open(
            absoluteRoute('fiscal.documents.events.print', {
                fiscalDocument: payload.fiscalDocument,
                event: payload.event,
            }),
            payload.title ?? 'Comprovante fiscal',
        );
    }, [flash?.fiscal_event_print, open]);

    return null;
}
