import FileDropzone from '@/Components/FileDropzone';
import Icon from '@/Components/Icon';
import Modal from '@/Components/Modal';
import { useConfirm } from '@/Components/ConfirmDialog';
import { fileIconName, formatFileSize } from '@/utils/files';
import { exceedsLambdaPayload } from '@/utils/lambdaPayload';
import { presignUpload } from '@/utils/presignedUpload';
import { reloadModalProps } from '@/utils/workspacePartialVisit';
import { router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

export default function AttachmentManager({
    attachments = [],
    storeRoute,
    storeParams,
    collection = 'documents',
    accept = '*',
    multiple = true,
    disabled = false,
    disabledMessage = 'Salve o cadastro para enviar arquivos.',
    emptyMessage = 'Nenhum arquivo enviado.',
    reloadOnly = ['modalProps', 'attachments'],
    modalType = 'edit',
}) {
    const confirm = useConfirm();
    const page = usePage();
    const [uploading, setUploading] = useState(false);
    const [error, setError] = useState(null);
    const [preview, setPreview] = useState(null);
    const [editingId, setEditingId] = useState(null);
    const [draftName, setDraftName] = useState('');
    const [items, setItems] = useState(attachments);
    const recordId = typeof storeParams === 'object' && storeParams !== null
        ? Object.values(storeParams)[0]
        : storeParams;
    const pageAttachments = page.props.attachments ?? page.props.modalProps?.attachments ?? attachments;

    useEffect(() => {
        setItems(Array.isArray(pageAttachments) ? pageAttachments : []);
    }, [pageAttachments]);

    const visibleItems = useMemo(
        () => items.filter((item) => !collection || item.collection === collection || !item.collection),
        [collection, items],
    );

    const reload = () => {
        if (recordId) {
            reloadModalProps({ _modal: modalType, _record: recordId }, reloadOnly);

            return;
        }

        reloadModalProps({}, reloadOnly);
    };

    const uploadFiles = async (files) => {
        if (disabled || !storeRoute || files.length === 0) {
            return;
        }

        setError(null);
        setUploading(true);

        const finish = {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            onError: (errors) => {
                setError(errors.files || errors['files.0'] || errors.file || 'Não foi possível enviar o arquivo.');
            },
            onFinish: () => setUploading(false),
            onSuccess: reload,
        };

        if (files.some((file) => exceedsLambdaPayload(file.size))) {
            try {
                const temporaryUploads = [];

                for (const file of files) {
                    const uploaded = await presignUpload(file);
                    temporaryUploads.push({
                        key: uploaded.key,
                        name: uploaded.name,
                        mime: uploaded.mime,
                    });
                }

                router.post(
                    route(storeRoute, storeParams),
                    { temporary_uploads: temporaryUploads, collection },
                    finish,
                );
            } catch (error) {
                setUploading(false);
                setError(error?.message || 'Não foi possível enviar o arquivo.');
            }

            return;
        }

        router.post(
            route(storeRoute, storeParams),
            { files, collection },
            { ...finish, forceFormData: true },
        );
    };

    const startRename = (attachment) => {
        setEditingId(attachment.id);
        setDraftName(attachment.filename);
    };

    const cancelRename = () => {
        setEditingId(null);
        setDraftName('');
    };

    const saveRename = (attachment) => {
        const filename = draftName.trim();

        if (!filename || filename === attachment.filename) {
            cancelRename();
            return;
        }

        setItems((current) => current.map((item) => (item.id === attachment.id ? { ...item, filename } : item)));
        cancelRename();

        router.patch(
            route('attachments.update', attachment.id),
            { filename },
            {
                preserveScroll: true,
                preserveState: true,
                preserveUrl: true,
                onSuccess: reload,
            },
        );
    };

    const removeAttachment = async (attachment) => {
        const accepted = await confirm({
            title: 'Remover arquivo?',
            message: `“${attachment.filename}” será excluído e não poderá ser recuperado.`,
            confirmLabel: 'Remover',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('attachments.destroy', attachment.id), {
            preserveScroll: true,
            preserveState: true,
            preserveUrl: true,
            onSuccess: reload,
        });
    };

    if (disabled) {
        return <p className="text-sm text-gray-500 dark:text-gray-400">{disabledMessage}</p>;
    }

    return (
        <div className="space-y-4">
            <FileDropzone
                accept={accept}
                multiple={multiple}
                uploading={uploading}
                error={error}
                onFiles={uploadFiles}
            />

            {visibleItems.length > 0 ? (
                <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {visibleItems.map((attachment) => (
                        <li
                            key={attachment.id}
                            className="group overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-900"
                        >
                            <button
                                type="button"
                                className="relative block h-36 w-full bg-gray-100 dark:bg-gray-800"
                                onClick={() => setPreview(attachment)}
                                title="Visualizar"
                            >
                                {attachment.is_image ? (
                                    <img
                                        src={attachment.url}
                                        alt={attachment.filename}
                                        className="h-full w-full object-cover"
                                    />
                                ) : (
                                    <span className="flex h-full flex-col items-center justify-center gap-2 text-gray-400">
                                        <Icon name={fileIconName(attachment)} className="text-3xl text-indigo-400" />
                                        <span className="text-xs uppercase tracking-wide">Pré-visualizar</span>
                                    </span>
                                )}
                                <span className="absolute right-2 top-2 hidden rounded-full bg-black/60 px-2 py-1 text-[11px] text-white group-hover:inline-flex">
                                    <Icon name="eye" className="mr-1" /> Ver
                                </span>
                            </button>
                            <div className="flex items-start justify-between gap-2 p-3">
                                <div className="min-w-0 flex-1">
                                    {editingId === attachment.id ? (
                                        <input
                                            autoFocus
                                            value={draftName}
                                            onChange={(event) => setDraftName(event.target.value)}
                                            onBlur={() => saveRename(attachment)}
                                            onKeyDown={(event) => {
                                                if (event.key === 'Enter') {
                                                    event.preventDefault();
                                                    saveRename(attachment);
                                                }
                                                if (event.key === 'Escape') {
                                                    event.preventDefault();
                                                    cancelRename();
                                                }
                                            }}
                                            className="block w-full rounded-md border-indigo-300 text-sm dark:border-indigo-500 dark:bg-gray-800"
                                        />
                                    ) : (
                                        <button
                                            type="button"
                                            className="block w-full truncate text-left text-sm font-medium text-gray-800 hover:text-indigo-600 hover:underline dark:text-gray-100 dark:hover:text-indigo-300"
                                            title="Clique para renomear"
                                            onClick={() => startRename(attachment)}
                                        >
                                            {attachment.filename}
                                        </button>
                                    )}
                                    <p className="mt-0.5 text-xs text-gray-400">{formatFileSize(attachment.size)}</p>
                                </div>
                                <button
                                    type="button"
                                    className="rounded p-1 text-red-500 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40"
                                    title="Remover"
                                    aria-label="Remover arquivo"
                                    onClick={() => removeAttachment(attachment)}
                                >
                                    <Icon name="trash" />
                                </button>
                            </div>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className="text-sm text-gray-500 dark:text-gray-400">{emptyMessage}</p>
            )}

            <PreviewModal attachment={preview} onClose={() => setPreview(null)} />
        </div>
    );
}

function PreviewModal({ attachment, onClose }) {
    if (!attachment) {
        return null;
    }

    return (
        <Modal show maxWidth="2xl" onClose={onClose} zIndex={320} usePortal>
            <div className="bg-white dark:bg-gray-900">
                <div className="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-gray-800">
                    <div className="min-w-0">
                        <h3 className="truncate text-sm font-semibold text-gray-900 dark:text-gray-100">{attachment.filename}</h3>
                        <p className="text-xs text-gray-400">{formatFileSize(attachment.size)}</p>
                    </div>
                    <div className="ml-3 flex items-center gap-2">
                        <a
                            href={attachment.url}
                            target="_blank"
                            rel="noreferrer"
                            className="rounded-md px-2 py-1 text-xs text-indigo-600 hover:bg-indigo-50 dark:text-indigo-300 dark:hover:bg-indigo-950/40"
                        >
                            Abrir original
                        </a>
                        <button
                            type="button"
                            onClick={onClose}
                            className="rounded-md p-1 text-gray-500 hover:bg-gray-100 dark:hover:bg-gray-800"
                            aria-label="Fechar preview"
                        >
                            <Icon name="xmark" />
                        </button>
                    </div>
                </div>
                <div className="max-h-[70vh] overflow-auto bg-gray-50 p-4 dark:bg-gray-950">
                    {attachment.is_image ? (
                        <img src={attachment.url} alt={attachment.filename} className="mx-auto max-h-[65vh] rounded-lg object-contain" />
                    ) : attachment.is_pdf ? (
                        <iframe title={attachment.filename} src={attachment.url} className="h-[65vh] w-full rounded-lg bg-white" />
                    ) : (
                        <div className="flex flex-col items-center justify-center gap-3 py-16 text-gray-500">
                            <Icon name={fileIconName(attachment)} className="text-4xl text-indigo-400" />
                            <p className="text-sm">Preview indisponível para este tipo de arquivo.</p>
                            <a href={attachment.url} download={attachment.filename} className="text-sm font-medium text-indigo-600 hover:underline">
                                Baixar arquivo
                            </a>
                        </div>
                    )}
                </div>
            </div>
        </Modal>
    );
}
