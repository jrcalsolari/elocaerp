import Icon from '@/Components/Icon';
import { displayConversationTitle } from '@/utils/aiConversationTitle';
import { formatDateTime } from '@/utils/datetime';

function relativeLabel(isoDate) {
    if (! isoDate) {
        return '';
    }

    const date = new Date(isoDate);
    const now = new Date();
    const diffMs = now - date;
    const diffMins = Math.floor(diffMs / 60000);

    if (diffMins < 1) {
        return 'Agora';
    }

    if (diffMins < 60) {
        return `${diffMins} min`;
    }

    const diffHours = Math.floor(diffMins / 60);

    if (diffHours < 24) {
        return `${diffHours}h`;
    }

    return formatDateTime(isoDate);
}

export default function AiConversationHistoryPanel({
    open,
    conversations,
    activeConversationId,
    loading,
    onClose,
    onSelect,
    onNewConversation,
}) {
    if (! open) {
        return null;
    }

    return (
        <div className="absolute inset-0 z-10 flex flex-col bg-white dark:bg-gray-900">
            <div className="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                <div>
                    <h3 className="text-sm font-semibold text-gray-900 dark:text-gray-100">Histórico</h3>
                    <p className="text-xs text-gray-500">Conversas desta tela</p>
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    className="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800"
                    aria-label="Voltar ao chat"
                >
                    <Icon name="arrow-left" />
                </button>
            </div>

            <div className="border-b border-gray-200 px-4 py-3 dark:border-gray-700">
                <button
                    type="button"
                    onClick={onNewConversation}
                    className="flex w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-indigo-700"
                >
                    <Icon name="plus" />
                    Nova conversa
                </button>
            </div>

            <div className="min-h-0 flex-1 overflow-y-auto p-2">
                {loading && (
                    <p className="px-3 py-4 text-sm text-gray-500">Carregando histórico…</p>
                )}

                {! loading && conversations.length === 0 && (
                    <p className="px-3 py-4 text-sm text-gray-500">
                        Nenhuma conversa ainda. Inicie uma nova solicitação acima.
                    </p>
                )}

                {! loading && conversations.map((item) => {
                    const isActive = item.id === activeConversationId;

                    return (
                        <button
                            key={item.id}
                            type="button"
                            onClick={() => onSelect(item.id)}
                            className={`mb-1 w-full rounded-xl px-3 py-3 text-left transition ${
                                isActive
                                    ? 'bg-indigo-50 ring-1 ring-indigo-200 dark:bg-indigo-950/40 dark:ring-indigo-800'
                                    : 'hover:bg-gray-50 dark:hover:bg-gray-800'
                            }`}
                        >
                            <div className="flex items-start justify-between gap-2">
                                <p className="line-clamp-1 text-sm font-medium text-gray-900 dark:text-gray-100">
                                    {displayConversationTitle(item)}
                                </p>
                                <span className="shrink-0 text-[10px] uppercase tracking-wide text-gray-400">
                                    {relativeLabel(item.updated_at)}
                                </span>
                            </div>
                            {item.preview && (
                                <p className="mt-1 line-clamp-2 text-xs text-gray-500 dark:text-gray-400">
                                    {item.preview}
                                </p>
                            )}
                            {item.message_count > 0 && (
                                <p className="mt-1 text-[10px] text-gray-400">
                                    {item.message_count} mensagem{item.message_count === 1 ? '' : 's'}
                                </p>
                            )}
                        </button>
                    );
                })}
            </div>
        </div>
    );
}
