/** Toast sem navegação Inertia (ações AJAX na mesma aba). */
export function pushEphemeralFlash(message, tone = 'success') {
    if (!message) {
        return;
    }

    window.dispatchEvent(
        new CustomEvent('gestaohub:ephemeral-flash', {
            detail: { message, tone },
        }),
    );
}