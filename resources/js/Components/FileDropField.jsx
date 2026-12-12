import FileDropzone from '@/Components/FileDropzone';
import Icon from '@/Components/Icon';
import { fileIconName, formatFileSize } from '@/utils/files';
import { useState } from 'react';

export default function FileDropField({
    accept,
    file = null,
    onChange,
    error = null,
    multiple = false,
    hint = 'Arraste o arquivo aqui ou clique para selecionar',
    caption,
    disabled = false,
    className = '',
}) {
    const [editing, setEditing] = useState(false);
    const [draftName, setDraftName] = useState(file?.name ?? '');

    const startRename = () => {
        if (!file) {
            return;
        }

        setDraftName(file.name);
        setEditing(true);
    };

    const saveRename = () => {
        const name = draftName.trim();
        setEditing(false);

        if (!file || !name || name === file.name) {
            return;
        }

        onChange(new File([file], name, { type: file.type, lastModified: file.lastModified }));
    };

    return (
        <div className={className}>
            <FileDropzone
                accept={accept}
                multiple={multiple}
                disabled={disabled}
                error={error}
                hint={hint}
                caption={caption}
                onFiles={(files) => {
                    setEditing(false);
                    onChange(multiple ? files : files[0] ?? null);
                }}
            />
            {multiple && Array.isArray(file) && file.length > 0 && (
                <p className="mt-2 text-sm text-gray-600 dark:text-gray-300">
                    {file.length} arquivo(s) selecionado(s)
                    {file.length === 1 && (
                        <>
                            {' '}
                            · <span className="text-gray-500 dark:text-gray-400">{file[0].name}</span>
                        </>
                    )}
                    {file.length > 1 && (
                        <>
                            {' '}
                            · {formatFileSize(file.reduce((total, item) => total + (item.size ?? 0), 0))} no total
                        </>
                    )}
                </p>
            )}
            {file && !multiple && (
                <div className="mt-3 flex items-center justify-between rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm dark:border-gray-700 dark:bg-gray-900">
                    <div className="flex min-w-0 items-center gap-2">
                        <Icon name={fileIconName({ filename: file.name, is_image: file.type.startsWith('image/') })} className="text-indigo-500" />
                        {editing ? (
                            <input
                                autoFocus
                                value={draftName}
                                onChange={(event) => setDraftName(event.target.value)}
                                onBlur={saveRename}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter') {
                                        event.preventDefault();
                                        saveRename();
                                    }
                                    if (event.key === 'Escape') {
                                        event.preventDefault();
                                        setEditing(false);
                                    }
                                }}
                                className="min-w-0 flex-1 rounded-md border-indigo-300 text-sm dark:border-indigo-500 dark:bg-gray-800"
                            />
                        ) : (
                            <button
                                type="button"
                                className="truncate font-medium text-gray-800 hover:text-indigo-600 hover:underline dark:text-gray-100 dark:hover:text-indigo-300"
                                title="Clique para renomear"
                                onClick={startRename}
                            >
                                {file.name}
                            </button>
                        )}
                        <span className="shrink-0 text-xs text-gray-400">{formatFileSize(file.size)}</span>
                    </div>
                    <button
                        type="button"
                        className="ml-3 text-xs text-red-600 hover:text-red-800"
                        onClick={() => {
                            setEditing(false);
                            onChange(null);
                        }}
                    >
                        Remover
                    </button>
                </div>
            )}
        </div>
    );
}
