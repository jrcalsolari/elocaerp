export function isAiMessageHiddenFromUi(message) {
    return Boolean(message?.metadata?.ui_hidden);
}

export function visibleAiMessages(messages) {
    return (messages ?? []).filter((message) => ! isAiMessageHiddenFromUi(message));
}
