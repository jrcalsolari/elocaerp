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
    };
}
