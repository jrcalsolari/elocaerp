import { useConfirm } from '@/Components/ConfirmDialog';
import { ICONS } from '@/config/icons';
import { fiscalDocumentTypeLabels } from '@/config/constants';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { canDownloadFiscalXml, canPrintFiscalDanfe, downloadFiscalXml } from '@/utils/fiscalDocument';
import { formatMoney } from '@/utils/money';
import { fiscalSetupBlockingMessage } from '@/utils/fiscalEmissionSetup';
import { router, usePage } from '@inertiajs/react';
import { useCallback } from 'react';

const JUSTIFICATION_MIN = 15;

export function canEmitFiscalDocument(row) {
    return row?.status !== 'authorized'
        && row?.status !== 'cancelled'
        && row?.status !== 'inutilized'
        && row?.status !== 'denied';
}

export function canInutilizeFiscalDocument(row) {
    return row?.status === 'draft';
}

function emitSummary(row) {
    const typeLabel = fiscalDocumentTypeLabels[row.type] ?? row.type;
    const lines = [`Tipo: ${typeLabel}`];

    if (row.partner?.name) {
        lines.push(`Destinatário: ${row.partner.name}`);
    }

    if (row.total != null && row.total !== '') {
        lines.push(`Total: ${formatMoney(row.total)}`);
    }

    lines.push('', 'Transmitir à SEFAZ?');

    return lines.join('\n');
}

/**
 * @param {{ onSuccess?: () => void, preserveScroll?: boolean }} [options]
 */
export function useFiscalDocumentActions(options = {}) {
    const confirm = useConfirm();
    const { open: openPrintPreview } = usePrintPreview();
    const fiscalReadiness = usePage().props.fiscalEmissionReadiness;
    const { onSuccess, preserveScroll = true } = options;

    const afterPost = useCallback(() => {
        onSuccess?.();
    }, [onSuccess]);

    const postOptions = {
        preserveScroll,
        onSuccess: afterPost,
    };

    const handleEmit = useCallback(async (row) => {
        // QA2-COM-056: o resumo compartilhado é da filial principal; documento de outra filial é conferido no servidor.
        const sameBranch = !row?.branch_id || !fiscalReadiness?.branch_id || row.branch_id === fiscalReadiness.branch_id;
        const blockMessage = sameBranch ? fiscalSetupBlockingMessage(fiscalReadiness, row?.type) : null;

        if (blockMessage) {
            await confirm({
                title: 'Configuração fiscal incompleta',
                message: `${blockMessage}\n\nAbra “O que usamos aqui” em Configurações ou a filial principal para concluir antes de transmitir.`,
                confirmLabel: 'Entendi',
                cancelLabel: 'Fechar',
                variant: 'primary',
            });

            return;
        }

        const accepted = await confirm({
            title: 'Reenviar documento fiscal?',
            message: emitSummary(row),
            confirmLabel: 'Transmitir',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.documents.emit', row.id), {}, postOptions);
    }, [confirm, fiscalReadiness, postOptions]);

    const handleCorrection = useCallback(async (row) => {
        const correction = await confirm({
            title: 'Carta de correção eletrônica',
            message: 'Informe o texto da CC-e (mínimo 15 caracteres). A SEFAZ validará e registrará o evento na NF-e autorizada.',
            confirmLabel: 'Enviar CC-e',
            cancelLabel: 'Voltar',
            variant: 'primary',
            prompt: {
                label: 'Carta de correção',
                placeholder: 'Descreva a correção',
                minLength: JUSTIFICATION_MIN,
            },
        });

        if (!correction) {
            return;
        }

        router.post(route('fiscal.documents.correction', row.id), { correction }, postOptions);
    }, [confirm, postOptions]);

    const handleRetryCorrection = useCallback(async (row, event) => {
        const previousText = event?.metadata?.correction ?? '';
        const correction = await confirm({
            title: 'Retransmitir carta de correção',
            message: 'Ajuste o texto se necessário e envie novamente à SEFAZ. Eventos rejeitados usam a mesma sequência quando ainda não foram autorizados.',
            confirmLabel: 'Retransmitir CC-e',
            cancelLabel: 'Voltar',
            variant: 'primary',
            prompt: {
                label: 'Texto da carta de correção',
                placeholder: 'Descreva a correção',
                minLength: JUSTIFICATION_MIN,
                defaultValue: previousText,
            },
        });

        if (!correction) {
            return;
        }

        router.post(
            route('fiscal.documents.events.retry-correction', { fiscalDocument: row.id, event: event.id }),
            { correction },
            postOptions,
        );
    }, [confirm, postOptions]);

    const handleCancel = useCallback(async (row) => {
        const reason = await confirm({
            title: 'Cancelar documento fiscal?',
            message: 'O cancelamento será transmitido à SEFAZ. Informe o motivo.',
            confirmLabel: 'Cancelar documento',
            cancelLabel: 'Voltar',
            prompt: {
                label: 'Motivo do cancelamento',
                placeholder: 'Justificativa legal do cancelamento',
                minLength: JUSTIFICATION_MIN,
            },
        });

        if (!reason) {
            return;
        }

        router.post(route('fiscal.documents.cancel', row.id), { reason }, postOptions);
    }, [confirm, postOptions]);

    const handleInutilize = useCallback(async (row) => {
        const justification = await confirm({
            title: 'Inutilizar número?',
            message: 'Use somente para faixa ou número não utilizado. Informe a justificativa.',
            confirmLabel: 'Inutilizar',
            cancelLabel: 'Voltar',
            prompt: {
                label: 'Justificativa da inutilização',
                placeholder: 'Justificativa legal da inutilização',
                minLength: JUSTIFICATION_MIN,
            },
        });

        if (!justification) {
            return;
        }

        router.post(route('fiscal.documents.inutilize', row.id), { justification }, postOptions);
    }, [confirm, postOptions]);

    const buildMenuItems = useCallback((row) => {
        if (!row?.id) {
            return [];
        }

        const items = [];

        if (canEmitFiscalDocument(row)) {
            items.push({
                key: 'emit',
                icon: ICONS.emit,
                label: 'Reenviar',
                onClick: () => handleEmit(row),
            });
        }

        if (canPrintFiscalDanfe(row)) {
            items.push({
                key: 'danfe',
                icon: ICONS.danfe,
                label: 'DANFE',
                onClick: () => openPrintPreview(
                    absoluteRoute('fiscal.documents.danfe', row.id),
                    `DANFE — ${row.number ?? row.id}`,
                ),
            });
        }

        if (canDownloadFiscalXml(row)) {
            items.push({
                key: 'xml',
                icon: 'file-code',
                label: 'Baixar XML',
                onClick: () => downloadFiscalXml(row.id),
            });
        }

        if (row.status === 'authorized') {
            items.push({
                key: 'print',
                icon: ICONS.print,
                label: 'Imprimir',
                onClick: () => openPrintPreview(
                    absoluteRoute('fiscal.documents.print', row.id),
                    `Documento fiscal — ${row.number ?? row.id}`,
                ),
            });

            if (row.type === 'nfe') {
                items.push({
                    key: 'cce',
                    icon: ICONS.correction,
                    label: 'Carta de correção',
                    onClick: () => handleCorrection(row),
                });
            }

            items.push({
                key: 'cancel',
                icon: ICONS.cancel,
                label: 'Cancelar NF',
                onClick: () => handleCancel(row),
            });
        }

        if (canInutilizeFiscalDocument(row)) {
            items.push({
                key: 'inutilize',
                icon: ICONS.inutilize,
                label: 'Inutilizar',
                onClick: () => handleInutilize(row),
            });
        }

        return items;
    }, [handleCancel, handleCorrection, handleEmit, handleInutilize, openPrintPreview]);

    return {
        handleEmit,
        handleCorrection,
        handleRetryCorrection,
        handleCancel,
        handleInutilize,
        buildMenuItems,
    };
}
