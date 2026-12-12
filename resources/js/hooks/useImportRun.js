import { useTenantChannel } from '@/hooks/useTenantChannel';
import { presignUpload } from '@/utils/presignedUpload';
import { router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';

const RUNNING_PHASES = ['analyzing', 'validating', 'importing'];
const POLL_INTERVAL_MS = 3500;

/**
 * Estado de uma importação do assistente.
 *
 * O arquivo vai direto ao bucket temporário (URL pré-assinada); o backend só recebe a chave e processa
 * na fila. O progresso chega pelo canal realtime do run; se o realtime não estiver disponível, um
 * polling leve mantém a tela atualizada enquanto uma etapa roda.
 */
export default function useImportRun(entityKey) {
    const [run, setRun] = useState(null);
    const [uploading, setUploading] = useState(false);
    const [uploadProgress, setUploadProgress] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const [liveProgress, setLiveProgress] = useState(null);
    const lastEventAt = useRef(0);
    const runRef = useRef(null);

    useEffect(() => {
        runRef.current = run;
    }, [run]);

    const visit = useCallback((method, url, data = {}) => new Promise((resolve) => {
        setBusy(true);
        setError(null);

        router.visit(url, {
            method,
            data,
            preserveState: true,
            preserveScroll: true,
            preserveUrl: true,
            only: ['flash', 'errors'],
            onSuccess: (page) => {
                const next = page.props.flash?.import_run;
                const errors = page.props.errors ?? {};
                const firstError = Object.values(errors)[0];

                if (firstError) {
                    setError(Array.isArray(firstError) ? firstError[0] : firstError);
                }

                if (next) {
                    setRun(next);
                    setLiveProgress(null);
                }

                resolve(next ?? null);
            },
            onError: (errors) => {
                const firstError = Object.values(errors ?? {})[0];
                setError(Array.isArray(firstError) ? firstError[0] : (firstError || 'Não foi possível concluir a operação.'));
                resolve(null);
            },
            onFinish: () => setBusy(false),
        });
    }), []);

    const start = useCallback(async (file) => {
        setError(null);
        setUploading(true);
        setUploadProgress(5);

        let uploaded;

        try {
            const ticker = window.setInterval(() => setUploadProgress((value) => Math.min(90, value + 7)), 250);
            uploaded = await presignUpload(file).finally(() => window.clearInterval(ticker));
            setUploadProgress(100);
        } catch (uploadError) {
            setError(uploadError.message || 'Não foi possível enviar o arquivo.');
            setUploading(false);

            return null;
        }

        setUploading(false);

        return visit('post', route('imports.store', entityKey), { key: uploaded.key, name: file.name });
    }, [entityKey, visit]);

    const refresh = useCallback(() => {
        const current = runRef.current;

        return current ? visit('post', route('imports.refresh', current.id)) : Promise.resolve(null);
    }, [visit]);

    const configure = useCallback((payload) => {
        const current = runRef.current;

        return current ? visit('put', route('imports.update', current.id), payload) : Promise.resolve(null);
    }, [visit]);

    const commit = useCallback(() => {
        const current = runRef.current;

        return current ? visit('post', route('imports.commit', current.id)) : Promise.resolve(null);
    }, [visit]);

    const discard = useCallback(async () => {
        const current = runRef.current;

        if (current && !RUNNING_PHASES.includes(current.phase) && current.phase !== 'completed') {
            await visit('delete', route('imports.destroy', current.id));
        }

        setRun(null);
        setLiveProgress(null);
        setError(null);
    }, [visit]);

    const reset = useCallback(() => {
        setRun(null);
        setLiveProgress(null);
        setError(null);
    }, []);

    useTenantChannel(run ? `imports.${run.id}` : null, '.import.run.progressed', (payload) => {
        lastEventAt.current = Date.now();
        const current = runRef.current;

        if (!current || payload.run_id !== current.id) {
            return;
        }

        if (payload.phase !== current.phase) {
            refresh();

            return;
        }

        setLiveProgress({ processed: payload.processed, total: payload.total, message: payload.message });
    });

    const running = Boolean(run && RUNNING_PHASES.includes(run.phase));

    useEffect(() => {
        if (!running) {
            return undefined;
        }

        const timer = window.setInterval(() => {
            if (Date.now() - lastEventAt.current > POLL_INTERVAL_MS) {
                refresh();
            }
        }, POLL_INTERVAL_MS);

        return () => window.clearInterval(timer);
    }, [running, refresh]);

    return {
        run,
        running,
        uploading,
        uploadProgress,
        busy,
        error,
        setError,
        progress: {
            processed: liveProgress?.processed ?? run?.processed_rows ?? 0,
            total: liveProgress?.total ?? run?.total_rows ?? 0,
            message: liveProgress?.message ?? run?.message ?? null,
        },
        start,
        refresh,
        configure,
        commit,
        discard,
        reset,
    };
}
