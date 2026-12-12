import PageRenderer from '@/Components/Construtor/PageRenderer';
import CodegenPreviewPanel from '@/Components/Construtor/CodegenPreviewPanel';

export default function ConstrutorPageLoader({ page, runtimeContext, device, onError = null, fixing = false }) {
    const renderMode = page.render_mode ?? 'schema';

    if (renderMode === 'codegen' && (page.files?.length ?? 0) > 0) {
        return (
            <CodegenPreviewPanel
                page={page}
                runtimeContext={runtimeContext}
                device={device}
                errors={[]}
                onError={onError}
                fixing={fixing}
            />
        );
    }

    return <PageRenderer schema={page.schema} runtimeContext={runtimeContext} device={device} />;
}
