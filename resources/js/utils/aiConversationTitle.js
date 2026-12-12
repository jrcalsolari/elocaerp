const GENERIC_TITLES = new Set(['', 'elis', 'gia', 'nova conversa', 'conversa']);

export function displayConversationTitle(conversation, fallback = 'Conversa') {
    const stored = String(conversation?.title ?? '').trim();

    if (stored && ! GENERIC_TITLES.has(stored.toLowerCase())) {
        return stored;
    }

    const messages = conversation?.messages ?? [];
    const firstUser = String(
        messages.find((message) => message.role === 'user')?.content
        ?? conversation?.first_user_message?.content
        ?? '',
    ).trim();

    if (firstUser) {
        return firstUser.length > 60 ? `${firstUser.slice(0, 57)}...` : firstUser;
    }

    return ['', 'elis', 'gia'].includes(stored.toLowerCase()) ? fallback : stored;
}
