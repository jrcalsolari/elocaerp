import FiscalRejectionAiFlow from '@/Components/Ai/FiscalRejectionAiFlow';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

function RejectionNoticeModal({ payload, onDismiss, onAnalyze }) {
    if (! payload) {
        return null;
    }

    return createPortal(
        <div className="fixed inset-0 z-[10020] flex items-center justify-center bg-gray-900/50 p-4">
            <div className="w-full max-w-md rounded-xl border border-gray-200 bg-white p-5 shadow-xl dark:border-gray-700 dark:bg-gray-900">
                <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">
                    {payload.title ?? 'NF-e rejeitada'}
                </h2>
                <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
                    {payload.detail ?? 'A SEFAZ rejeitou a NF-e. Revise os dados e tente reenviar.'}
                </p>
                <div className="mt-5 flex flex-wrap justify-end gap-2">
                    {payload.fiscal_document_id && (
                        <SecondaryButton type="button" icon="robot" onClick={onAnalyze}>
                            Analisar com IA
                        </SecondaryButton>
                    )}
                    <PrimaryButton type="button" onClick={onDismiss}>
                        Entendi
                    </PrimaryButton>
                </div>
            </div>
        </div>,
        document.body,
    );
}

/**
 * Após faturar venda: abre DANFE se autorizada; modal com motivo se rejeitada.
 */
export default function SaleBillResultFlash() {
    const { flash } = usePage().props;
    const { open } = usePrintPreview();
    const handledKeyRef = useRef(null);
    const [rejectionModal, setRejectionModal] = useState(null);
    const [aiFlowOpen, setAiFlowOpen] = useState(false);
    const [aiPayload, setAiPayload] = useState(null);

    const handleBillResult = useCallback((payload) => {
        if (! payload?.outcome) {
            return;
        }

        if (payload.outcome === 'authorized') {
            open(
                absoluteRoute('operation.sales.nfe.danfe', payload.sale_id),
                payload.title ?? 'DANFE — NF-e',
            );

            return;
        }

        if (payload.outcome === 'rejected') {
            setRejectionModal(payload);
        }
    }, [open]);

    useEffect(() => {
        const payload = flash?.sale_bill_result;

        if (! payload?.outcome || ! payload?.sale_id) {
            return;
        }

        const key = `${payload.outcome}:${payload.sale_id}:${payload.detail ?? payload.title ?? ''}`;

        if (handledKeyRef.current === key) {
            return;
        }

        handledKeyRef.current = key;
        handleBillResult(payload);
    }, [flash?.sale_bill_result, handleBillResult]);

    const dismissRejection = () => setRejectionModal(null);

    const openAiFromRejection = () => {
        if (! rejectionModal?.fiscal_document_id) {
            return;
        }

        setAiPayload(rejectionModal);
        setRejectionModal(null);
        setAiFlowOpen(true);
    };

    return (
        <>
            <RejectionNoticeModal
                payload={rejectionModal}
                onDismiss={dismissRejection}
                onAnalyze={openAiFromRejection}
            />

            <FiscalRejectionAiFlow
                open={aiFlowOpen}
                fiscalDocumentId={aiPayload?.fiscal_document_id}
                commercialDocumentId={aiPayload?.sale_id}
                rejectionDetail={aiPayload?.detail}
                onClose={() => {
                    setAiFlowOpen(false);
                    setAiPayload(null);
                }}
                onBillResult={handleBillResult}
            />
        </>
    );
}
