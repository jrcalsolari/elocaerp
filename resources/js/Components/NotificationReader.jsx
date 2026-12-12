import RichContent from '@/Components/RichContent';
import { formatMessageTimestamp } from '@/utils/datetime';
import { Dialog, DialogPanel, DialogTitle, Transition, TransitionChild } from '@headlessui/react';
import { router } from '@inertiajs/react';
import { createPortal } from 'react-dom';

export function openNotificationUrl(url) {
    try {
        const target = new URL(url, window.location.origin);

        if (target.origin === window.location.origin) {
            router.visit(`${target.pathname}${target.search}${target.hash}`);

            return;
        }
    } catch {
        // URL inválida cai no fallback abaixo.
    }

    window.open(url, '_blank', 'noopener,noreferrer');
}

export default function NotificationReader({ item, show, onClose }) {
    return createPortal(
        <Transition show={show} leave="duration-200">
            <Dialog
                as="div"
                data-notification-reader="true"
                className="fixed inset-0 z-[260] flex items-center justify-center overflow-y-auto px-4 py-6"
                onClose={onClose}
            >
                <TransitionChild
                    enter="ease-out duration-200"
                    enterFrom="opacity-0"
                    enterTo="opacity-100"
                    leave="ease-in duration-150"
                    leaveFrom="opacity-100"
                    leaveTo="opacity-0"
                >
                    <div className="absolute inset-0 bg-gray-900/50" />
                </TransitionChild>

                <TransitionChild
                    enter="ease-out duration-200"
                    enterFrom="opacity-0 translate-y-2"
                    enterTo="opacity-100 translate-y-0"
                    leave="ease-in duration-150"
                    leaveFrom="opacity-100 translate-y-0"
                    leaveTo="opacity-0 translate-y-2"
                >
                    <DialogPanel className="relative z-10 flex max-h-[min(80vh,40rem)] w-full max-w-2xl flex-col overflow-hidden rounded-lg bg-white shadow-xl dark:bg-gray-900">
                        <div className="flex items-start justify-between gap-3 border-b border-gray-100 px-5 py-4 dark:border-gray-800">
                            <div className="min-w-0">
                                <DialogTitle className="text-base font-semibold text-gray-900 dark:text-gray-100">
                                    {item?.title ?? 'Notificação'}
                                </DialogTitle>
                                <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {formatMessageTimestamp(item?.createdAt ?? item?.created_at)}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-md p-1.5 text-gray-400 hover:bg-gray-100 hover:text-gray-700 dark:hover:bg-gray-800 dark:hover:text-gray-200"
                                aria-label="Fechar notificação"
                            >
                                <i className="fa-solid fa-xmark" aria-hidden />
                            </button>
                        </div>
                        <div className="min-h-0 flex-1 overflow-y-auto px-5 py-4">
                            {item?.body ? (
                                <RichContent text={item.body} />
                            ) : (
                                <p className="text-sm text-gray-500 dark:text-gray-400">Esta notificação não tem mensagem.</p>
                            )}
                        </div>
                        <div className="flex justify-end gap-2 border-t border-gray-100 px-5 py-3 dark:border-gray-800">
                            {item?.url ? (
                                <button
                                    type="button"
                                    onClick={() => {
                                        openNotificationUrl(item.url);
                                        onClose();
                                    }}
                                    className="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-500"
                                >
                                    Abrir registro
                                </button>
                            ) : null}
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800"
                            >
                                Fechar
                            </button>
                        </div>
                    </DialogPanel>
                </TransitionChild>
            </Dialog>
        </Transition>,
        document.body,
    );
}
