import FullscreenModal from '@/Components/FullscreenModal';
import Icon from '@/Components/Icon';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { PDV_SALE_COMPLETE_Z_INDEX, pdvPrintPreviewOptions } from '@/Pages/Platform/Pdv/pdvZIndex';
import { useConfirm } from '@/Components/ConfirmDialog';
import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import { fiscalSetupBlockingMessage } from '@/utils/fiscalEmissionSetup';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { formatMoney } from '@/utils/money';

export default function PdvSaleCompleteModal({
    sale,
    emitNfceMode = '0',
    onClose,
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const fiscalReadiness = usePage().props.fiscalEmissionReadiness;
    const confirm = useConfirm();
    const [emitting, setEmitting] = useState(false);
    const [nfceEmitted, setNfceEmitted] = useState(Boolean(sale?.nfce_emitted));
    const [fiscalDocumentId, setFiscalDocumentId] = useState(sale?.fiscal_document_id ?? null);

    if (!sale) {
        return null;
    }

    const nfceEnabled = emitNfceMode !== '0';

    const printReceipt = () => {
        openPrintPreview(
            absoluteRoute('platform.pdv.sales.receipt', sale.id),
            `Recibo — ${sale.number}`,
            pdvPrintPreviewOptions,
        );
    };

    const printFiscalCoupon = () => {
        if (!fiscalDocumentId) {
            return;
        }

        openPrintPreview(
            absoluteRoute('fiscal.documents.print', fiscalDocumentId),
            `Cupom fiscal — ${sale.number}`,
            pdvPrintPreviewOptions,
        );
    };

    const emitNfce = async () => {
        const blockMessage = fiscalSetupBlockingMessage(fiscalReadiness, 'nfce');

        if (blockMessage) {
            await confirm({
                title: 'Configuração fiscal incompleta',
                message: `${blockMessage}\n\nAbra Configurações → O que usamos aqui para configurar certificado e CSC.`,
                confirmLabel: 'Entendi',
                cancelLabel: 'Fechar',
                variant: 'primary',
            });

            return;
        }

        setEmitting(true);
        router.post(route('platform.pdv.sales.emit-nfce', sale.id), {}, {
            preserveScroll: true,
            preserveUrl: true,
            onSuccess: (page) => {
                const emitted = page.props.terminal?.nfceEmitted;
                if (emitted?.fiscal_document_id) {
                    setFiscalDocumentId(emitted.fiscal_document_id);
                    setNfceEmitted(true);
                }
            },
            onFinish: () => setEmitting(false),
        });
    };

    return (
        <FullscreenModal show onClose={onClose} zIndex={PDV_SALE_COMPLETE_Z_INDEX} closeable={false}>
            <div className="flex h-full flex-col items-center justify-center bg-gradient-to-br from-slate-900 via-slate-800 to-emerald-950 px-6 py-12 text-white" data-tour-surface="overlay" data-tour-overlay="show">
                <div className="w-full max-w-2xl text-center">
                    <div className="mx-auto flex h-24 w-24 items-center justify-center rounded-full bg-emerald-500/20 ring-4 ring-emerald-400/30">
                        <Icon name="circle-check" className="text-5xl text-emerald-400" />
                    </div>

                    <h1 className="mt-8 text-3xl font-black uppercase tracking-wide sm:text-4xl">
                        Venda finalizada com sucesso!
                    </h1>
                    <p className="mt-3 text-lg text-slate-300">
                        {sale.number} · {formatMoney(sale.total)}
                    </p>

                    <p className="mt-8 text-sm font-semibold uppercase tracking-widest text-slate-400">
                        Como deseja encerrar?
                    </p>

                    {nfceEnabled && !nfceEmitted && (
                        <div className="mx-auto mt-4 max-w-lg text-left">
                            <FiscalEmissionSetupAlert documentType="nfce" title="Para emitir NFC-e" className="!mb-0" />
                        </div>
                    )}

                    <div className="mt-4 grid gap-4 sm:grid-cols-1">
                        <ActionCard
                            icon="cart-plus"
                            label="Iniciar nova venda"
                            description="Voltar ao terminal com carrinho limpo"
                            tone="indigo"
                            onClick={onClose}
                        />
                        <ActionCard
                            icon="receipt"
                            label="Recibo"
                            description="Comprovante não fiscal da venda (80 mm)"
                            tone="slate"
                            onClick={printReceipt}
                        />
                        {nfceEnabled && !nfceEmitted && (
                            <ActionCard
                                icon="file-invoice"
                                label={emitting ? 'Emitindo NFC-e...' : 'NFC-e'}
                                description="Emitir nota fiscal de consumidor eletrônica"
                                tone="emerald"
                                onClick={emitNfce}
                                disabled={emitting}
                            />
                        )}
                        {nfceEnabled && nfceEmitted && fiscalDocumentId && (
                            <ActionCard
                                icon="print"
                                label="Cupom fiscal"
                                description="Imprimir DANFE NFC-e autorizada"
                                tone="amber"
                                onClick={printFiscalCoupon}
                            />
                        )}
                        {nfceEnabled && !nfceEmitted && (
                            <ActionCard
                                icon="print"
                                label="Cupom fiscal"
                                description="Disponível após emitir a NFC-e"
                                tone="amber"
                                disabled
                            />
                        )}
                    </div>

                    <button
                        type="button"
                        onClick={onClose}
                        className="mt-8 text-sm font-medium text-slate-400 underline-offset-4 hover:text-white hover:underline"
                    >
                        Continuar no terminal
                    </button>
                </div>
            </div>
        </FullscreenModal>
    );
}

function ActionCard({ icon, label, description, tone, onClick, disabled = false }) {
    const tones = {
        indigo: 'border-indigo-400/40 bg-indigo-500/10 hover:bg-indigo-500/20',
        slate: 'border-white/20 bg-white/5 hover:bg-white/10',
        emerald: 'border-emerald-400/40 bg-emerald-500/10 hover:bg-emerald-500/20',
        amber: 'border-amber-400/40 bg-amber-500/10 hover:bg-amber-500/20',
    };

    return (
        <button
            type="button"
            onClick={onClick}
            disabled={disabled}
            className={`flex w-full items-center gap-4 rounded-2xl border-2 px-6 py-5 text-left transition disabled:cursor-not-allowed disabled:opacity-50 ${tones[tone] ?? tones.slate}`}
        >
            <span className="flex h-14 w-14 shrink-0 items-center justify-center rounded-xl bg-white/10">
                <Icon name={icon} className="text-2xl" />
            </span>
            <span>
                <span className="block text-lg font-bold uppercase tracking-wide">{label}</span>
                <span className="mt-0.5 block text-sm text-slate-300">{description}</span>
            </span>
            {!disabled && (
                <Icon name="chevron-right" className="ml-auto shrink-0 text-slate-400" />
            )}
        </button>
    );
}
