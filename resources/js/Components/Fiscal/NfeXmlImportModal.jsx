import CompactFormModal from '@/Components/CompactFormModal';
import FileDropzone from '@/Components/FileDropzone';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';

export default function NfeXmlImportModal({
    open,
    onClose,
    importRoute,
    title = 'Importar NF-e (XML)',
    description = 'Envie o arquivo XML da nota fiscal de compra. O sistema criará a compra em aberto e vinculará o documento fiscal automaticamente.',
}) {
    const { errors } = usePage().props;
    const [uploading, setUploading] = useState(false);
    const [selectedFile, setSelectedFile] = useState(null);

    if (!open) {
        return null;
    }

    const handleClose = () => {
        if (uploading) {
            return;
        }

        setSelectedFile(null);
        onClose();
    };

    const handleImport = () => {
        if (!selectedFile || uploading) {
            return;
        }

        setUploading(true);

        router.post(importRoute, { xml_file: selectedFile }, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => {
                setUploading(false);
                setSelectedFile(null);
            },
            onSuccess: () => {
                onClose();
            },
        });
    };

    return (
        <CompactFormModal title={title} maxWidth="lg" onClose={handleClose} tourOverlay="create">
            <div className="space-y-4">
                <p className="text-sm text-gray-600 dark:text-gray-400">
                    {description}
                </p>

                <FileDropzone
                    accept=".xml,text/xml,application/xml"
                    multiple={false}
                    uploading={uploading}
                    error={errors?.xml}
                    hint={selectedFile ? selectedFile.name : 'Arraste o XML da NF-e ou clique para selecionar'}
                    onFiles={(files) => setSelectedFile(files[0] ?? null)}
                />

                {selectedFile && !uploading && (
                    <div className="rounded-lg border border-indigo-100 bg-indigo-50/60 px-3 py-2 text-sm text-indigo-800 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-200">
                        <span className="font-medium">Arquivo selecionado:</span>
                        {' '}
                        {selectedFile.name}
                        {' '}
                        <span className="text-indigo-600/80 dark:text-indigo-300/80">
                            ({Math.max(1, Math.round(selectedFile.size / 1024))} KB)
                        </span>
                    </div>
                )}

                <div className="flex flex-wrap justify-end gap-2 border-t border-gray-100 pt-4 dark:border-gray-800">
                    <SecondaryButton type="button" onClick={handleClose} disabled={uploading}>
                        Cancelar
                    </SecondaryButton>
                    <PrimaryButton
                        type="button"
                        icon={uploading ? 'spinner' : 'file-import'}
                        disabled={!selectedFile || uploading}
                        onClick={handleImport}
                    >
                        {uploading ? 'Importando…' : 'Importar XML'}
                    </PrimaryButton>
                </div>
            </div>
        </CompactFormModal>
    );
}
