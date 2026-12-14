export function buildRentalCancelConfirmMessage(cancelAssessment) {
    if (!cancelAssessment?.has_settled_titles) {
        return 'A locação será marcada como cancelada e permanecerá no histórico.';
    }

    const settledTitlesCount = cancelAssessment.settled_titles_count ?? 0;
    const openTitlesCount = cancelAssessment.open_titles_count ?? 0;

    const settledLine = settledTitlesCount === 1
        ? 'Existe 1 título financeiro já pago ou baixado.'
        : `Existem ${settledTitlesCount} títulos financeiros já pagos ou baixados.`;

    const openLine = openTitlesCount > 0
        ? (openTitlesCount === 1
            ? ' O título em aberto vinculado será cancelado.'
            : ` Os ${openTitlesCount} títulos em aberto vinculados serão cancelados.`)
        : '';

    return `${settledLine} Esses títulos quitados não serão alterados e permanecem no financeiro.${openLine} A locação será cancelada para interromper novas cobranças e ciclos futuros.`;
}

export function buildRentalCancelConfirmOptions(cancelAssessment) {
    return {
        title: 'Cancelar locação?',
        message: buildRentalCancelConfirmMessage(cancelAssessment),
        confirmLabel: 'Sim, cancelar',
        cancelLabel: 'Voltar',
        prompt: rentalCancelReasonPrompt,
    };
}

// RN-AUD-05 (QA2-COM-025): o motivo é obrigatório e vai no corpo do POST como `reason`.
export const rentalCancelReasonPrompt = {
    label: 'Motivo do cancelamento',
    placeholder: 'Ex.: cliente desistiu da obra',
    minLength: 3,
};

// RN-AUD-05 (QA2-COM-054): cancelamento em lote de documento com efeito (venda, pedido de compra) pede motivo.
export const documentCancelReasonPrompt = {
    label: 'Motivo do cancelamento',
    placeholder: 'Ex.: pedido lançado em duplicidade',
    minLength: 3,
};
