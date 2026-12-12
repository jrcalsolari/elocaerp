import PageRenderer from '@/Components/Construtor/PageRenderer';
import CodegenRuntimePreview from '@/Components/Construtor/CodegenRuntimePreview';

export default function CodegenPreviewPanel({ page, runtimeContext, device, errors = [], onError = null, fixing = false }) {
    const hasFiles = (page.files?.length ?? 0) > 0;
    const fileSignature = (page.files ?? []).map((file) => `${file.path}:${file.hash ?? ''}`).join('|');
    const hasSchemaContent = (page.schema?.layout?.components?.length ?? 0) > 0;

    if (hasFiles) {
        return (
            <CodegenRuntimePreview
                pageId={page.id}
                fileSignature={fileSignature}
                validationErrors={errors}
                onError={onError}
                fixing={fixing}
                published={page.published === true}
            />
        );
    }

    if (errors.length > 0) {
        return (
            <div className="space-y-4">
                <div className="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950">
                    <h3 className="text-sm font-semibold text-red-800 dark:text-red-200">Erro no preview codegen</h3>
                    <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-red-700 dark:text-red-300">
                        {errors.map((error) => (
                            <li key={error}>{error}</li>
                        ))}
                    </ul>
                </div>
                {hasSchemaContent && (
                    <PageRenderer schema={page.schema} runtimeContext={runtimeContext} device={device} />
                )}
            </div>
        );
    }

    if (hasSchemaContent) {
        return <PageRenderer schema={page.schema} runtimeContext={runtimeContext} device={device} />;
    }

    return (
        <div className="rounded-lg border border-indigo-200 bg-indigo-50 p-6 dark:border-indigo-900 dark:bg-indigo-950">
            <h3 className="text-sm font-semibold text-indigo-900 dark:text-indigo-100">Preview</h3>
            <p className="mt-2 text-sm text-indigo-800 dark:text-indigo-200">
                Descreva a tela no chat — a IA gera código React executado aqui em tempo real.
            </p>
        </div>
    );
}
