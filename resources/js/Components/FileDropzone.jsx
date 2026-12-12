import Icon from '@/Components/Icon';
import InputError from '@/Components/InputError';
import { acceptMatches, normalizeAcceptString } from '@/utils/files';
import { useCallback, useEffect, useId, useRef, useState } from 'react';

export default function FileDropzone({
    accept,
    multiple = true,
    disabled = false,
    uploading = false,
    error = null,
    hint = 'Arraste arquivos aqui ou clique para selecionar',
    caption,
    compact = false,
    onFiles,
}) {
    const inputId = useId();
    const inputRef = useRef(null);
    const [dragOver, setDragOver] = useState(false);
    const acceptAttribute = normalizeAcceptString(accept);

    const handleFiles = useCallback(
        (fileList) => {
            if (disabled || uploading || !fileList?.length) {
                return;
            }

            const files = Array.from(fileList).filter((file) => acceptMatches(file, accept));

            if (files.length === 0) {
                return;
            }

            onFiles(multiple ? files : files.slice(0, 1));
        },
        [accept, disabled, multiple, onFiles, uploading],
    );

    useEffect(() => {
        const preventWindowNavigation = (event) => {
            if (event.dataTransfer?.types?.includes('Files')) {
                event.preventDefault();
            }
        };

        window.addEventListener('dragover', preventWindowNavigation);
        window.addEventListener('drop', preventWindowNavigation);

        return () => {
            window.removeEventListener('dragover', preventWindowNavigation);
            window.removeEventListener('drop', preventWindowNavigation);
        };
    }, []);

    return (
        <div>
            <label
                htmlFor={inputId}
                onDragEnter={(event) => {
                    event.preventDefault();
                    if (!disabled) {
                        setDragOver(true);
                    }
                }}
                onDragOver={(event) => {
                    event.preventDefault();
                    if (!disabled) {
                        setDragOver(true);
                    }
                }}
                onDragLeave={(event) => {
                    event.preventDefault();
                    setDragOver(false);
                }}
                onDrop={(event) => {
                    event.preventDefault();
                    setDragOver(false);
                    handleFiles(event.dataTransfer.files);
                }}
                className={`flex cursor-pointer items-center justify-center rounded-xl border-2 border-dashed text-center transition ${compact ? 'flex-row gap-3 px-3 py-2.5' : 'flex-col px-4 py-8'} ${
                    disabled
                        ? 'cursor-not-allowed border-gray-200 bg-gray-50 text-gray-400 dark:border-gray-800 dark:bg-gray-900/40'
                        : dragOver
                          ? 'border-indigo-500 bg-indigo-50 text-indigo-700 dark:border-indigo-400 dark:bg-indigo-950/40 dark:text-indigo-200'
                          : 'border-gray-300 bg-gray-50 text-gray-600 hover:border-indigo-400 hover:bg-indigo-50/60 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:border-indigo-500'
                }`}
            >
                <span className={`${compact ? 'h-8 w-8' : 'mb-3 h-12 w-12'} flex items-center justify-center rounded-full ${dragOver ? 'bg-indigo-100 text-indigo-600 dark:bg-indigo-900' : 'bg-white text-indigo-500 shadow-sm dark:bg-gray-800'}`}>
                    <Icon name={uploading ? 'spinner' : 'cloud-arrow-up'} className={uploading ? 'animate-spin' : ''} />
                </span>
                <span className="text-sm font-medium">
                    {uploading ? 'Enviando arquivos…' : hint}
                </span>
                {caption !== null && !compact && (
                    <span className="mt-1 text-xs text-gray-400 dark:text-gray-500">
                        {caption ?? (multiple ? 'Você pode enviar vários arquivos de uma vez.' : 'Selecione um arquivo.')}
                    </span>
                )}
                <input
                    ref={inputRef}
                    id={inputId}
                    type="file"
                    accept={acceptAttribute || undefined}
                    data-testid="file-dropzone-input"
                    multiple={multiple}
                    disabled={disabled || uploading}
                    className="hidden"
                    onChange={(event) => {
                        handleFiles(event.target.files);
                        event.target.value = '';
                    }}
                />
            </label>
            <InputError message={error} className="mt-2" />
        </div>
    );
}
