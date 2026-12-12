import FiscalRejectionAssistant from '@/Components/Ai/FiscalRejectionAssistant';
import { fetchFiscalRejectionBootstrap } from '@/utils/aiApi';
import { createPortal } from 'react-dom';
import { useCallback, useEffect, useState } from 'react';

function LoadingOverlay({ message }) {
    return createPortal(
        <div className="fixed inset-0 z-[10030] flex items-center justify-center bg-gray-900/40 p-4">
            <div className="rounded-xl border border-gray-200 bg-white px-6 py-4 text-sm text-gray-700 shadow-xl dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200">
                {message}
            </div>
        </div>,
        document.body,
    );
}

export default function FiscalRejectionAiFlow({
    fiscalDocumentId,
    commercialDocumentId = null,
    rejectionDetail = null,
    open,
    onClose,
    onBillResult,
    onReload,
}) {
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(null);
    const [bootstrap, setBootstrap] = useState(null);
    const [assistantOpen, setAssistantOpen] = useState(false);

    const reset = useCallback(() => {
        setBootstrap(null);
        setAssistantOpen(false);
        setError(null);
    }, []);

    useEffect(() => {
        if (! open || ! fiscalDocumentId) {
            reset();

            return;
        }

        let cancelled = false;

        (async () => {
            setLoading(true);
            setError(null);

            try {
                const data = await fetchFiscalRejectionBootstrap(fiscalDocumentId);

                if (cancelled) {
                    return;
                }

                if (rejectionDetail && ! data.rejection?.detail) {
                    data.rejection = { ...(data.rejection ?? {}), detail: rejectionDetail };
                }

                if (commercialDocumentId && ! data.commercial_document_id) {
                    data.commercial_document_id = commercialDocumentId;
                }

                setBootstrap(data);
                setAssistantOpen(true);
            } catch {
                if (! cancelled) {
                    setError('Não foi possível abrir o assistente de rejeição.');
                }
            } finally {
                if (! cancelled) {
                    setLoading(false);
                }
            }
        })();

        return () => {
            cancelled = true;
        };
    }, [open, fiscalDocumentId, commercialDocumentId, rejectionDetail, reset]);

    const handleClose = () => {
        reset();
        onClose?.();
    };

    if (! open) {
        return null;
    }

    if (error) {
        return (
            <div className="fixed bottom-4 right-4 z-[10030] max-w-sm rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-900 shadow-lg dark:border-red-900 dark:bg-red-950 dark:text-red-100">
                {error}
                <button type="button" className="ms-2 underline" onClick={handleClose}>
                    Fechar
                </button>
            </div>
        );
    }

    if (loading || ! bootstrap) {
        return <LoadingOverlay message="Analisando a rejeição…" />;
    }

    return (
        <FiscalRejectionAssistant
            open={assistantOpen}
            onClose={handleClose}
            bootstrap={bootstrap}
            onBillResult={onBillResult}
            onReload={onReload}
            zIndexClass="z-[10030]"
        />
    );
}
