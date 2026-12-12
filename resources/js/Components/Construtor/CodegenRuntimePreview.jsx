import { ThemeProvider } from '@/contexts/ThemeContext';
import React, { Component, Suspense, useEffect, useState } from 'react';
import ReactDOM from 'react-dom';
import * as ReactDOMClient from 'react-dom/client';
import * as jsxRuntime from 'react/jsx-runtime';
import * as jsxDevRuntime from 'react/jsx-dev-runtime';

function releaseConstrutorPageStyles(styleId) {
    if (styleId) {
        window.__releaseConstrutorPageStyles?.(styleId);
    }

    document.querySelectorAll('style[data-construtor="page"]').forEach((node) => {
        if (!node.textContent.includes('[data-construtor-page-root]')) {
            node.remove();
        }
    });
}

class PreviewErrorBoundary extends Component {
    constructor(props) {
        super(props);
        this.state = { error: null };
    }

    static getDerivedStateFromError(error) {
        return { error };
    }

    componentDidCatch(error, info) {
        this.props.onError?.({ kind: 'runtime', message: error?.message ?? String(error), detail: info?.componentStack ?? null });
    }

    render() {
        if (this.state.error) {
            return (
                <div className="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950">
                    <h3 className="text-sm font-semibold text-red-800 dark:text-red-200">Erro ao renderizar a tela</h3>
                    <p className="mt-2 text-sm text-red-700 dark:text-red-300">{this.state.error.message}</p>
                    {this.props.fixing && <p className="mt-2 text-xs text-red-600">Corrigindo automaticamente…</p>}
                </div>
            );
        }

        return this.props.children;
    }
}

/**
 * Carrega o bundle da tela gerada. No estúdio, `onError` registra os erros para o agente
 * (ReadPreviewErrorsTool) e dispara a correção automática; `fixing` indica que ela está em andamento.
 */
export default function CodegenRuntimePreview({ pageId, fileSignature, validationErrors = [], onError = null, fixing = false, published = false }) {
    const [PageComponent, setPageComponent] = useState(null);
    const [loadError, setLoadError] = useState(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        let cancelled = false;
        let blobUrl = null;
        let styleId = null;
        let released = false;

        async function loadModule() {
            setLoading(true);
            setLoadError(null);
            setPageComponent(null);

            try {
                window.__CONSTRUTOR_PREVIEW__ = {
                    React,
                    ReactDOM,
                    ReactDOMClient,
                    jsxRuntime,
                    jsxDevRuntime,
                };

                const params = new URLSearchParams();

                if (fileSignature) {
                    params.set('v', fileSignature);
                }

                if (published) {
                    params.set('published', '1');
                }

                const previewUrl = route('construtor.studio.preview-module', pageId) + (params.size ? `?${params}` : '');
                const response = await fetch(previewUrl, {
                    headers: { Accept: 'application/javascript', 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!response.ok) {
                    let message = 'Não foi possível compilar o preview desta tela.';

                    try {
                        const payload = await response.json();
                        const details = Array.isArray(payload.errors) ? payload.errors.filter(Boolean) : [];

                        if (details.length > 0) {
                            throw new Error(details.join('\n'));
                        }

                        if (payload.message) {
                            message = payload.message;
                        }
                    } catch (parseError) {
                        if (parseError instanceof Error && parseError.message !== message) {
                            throw parseError;
                        }
                    }

                    throw new Error(message);
                }

                const source = await response.text();
                blobUrl = URL.createObjectURL(new Blob([source], { type: 'text/javascript' }));
                const module = await import(/* @vite-ignore */ blobUrl);
                styleId = module.__construtorPageStyleId ?? null;

                if (cancelled) {
                    releaseConstrutorPageStyles(styleId);

                    return;
                }

                setPageComponent(() => module.default);
            } catch (error) {
                if (!cancelled) {
                    setLoadError(error.message ?? 'Falha ao carregar preview.');
                    onError?.({ kind: 'compile', message: error.message ?? 'Falha ao carregar preview.' });
                }
            } finally {
                if (blobUrl) {
                    URL.revokeObjectURL(blobUrl);
                }

                if (!cancelled) {
                    setLoading(false);
                }
            }
        }

        loadModule();

        return () => {
            cancelled = true;

            if (!released) {
                released = true;
                releaseConstrutorPageStyles(styleId);
            }

            if (blobUrl) {
                URL.revokeObjectURL(blobUrl);
            }
        };
    }, [pageId, fileSignature, published]);

    useEffect(() => {
        if (!onError || !PageComponent) {
            return undefined;
        }

        const handleRejection = (event) => {
            const reason = event?.reason;
            const status = reason?.response?.status;
            const url = reason?.config?.url ?? '';

            if (status || String(url).includes('/api/v1/')) {
                onError({
                    kind: 'api',
                    message: `Falha na API ${reason?.config?.method?.toUpperCase?.() ?? ''} ${url} (${status ?? 'sem resposta'})`.trim(),
                    detail: JSON.stringify(reason?.response?.data ?? {}).slice(0, 2000),
                });

                return;
            }

            if (String(reason?.stack ?? '').includes('blob:')) {
                onError({ kind: 'async', message: reason?.message ?? String(reason), detail: String(reason.stack).slice(0, 2000) });
            }
        };

        /** Erros em handlers (cliques, formulários) não passam pelo error boundary. */
        const handleWindowError = (event) => {
            if (String(event?.filename ?? '').startsWith('blob:') || String(event?.error?.stack ?? '').includes('blob:')) {
                onError({ kind: 'interaction', message: event?.message ?? 'Erro ao interagir com a tela', detail: String(event?.error?.stack ?? '').slice(0, 2000) });
            }
        };

        window.addEventListener('unhandledrejection', handleRejection);
        window.addEventListener('error', handleWindowError);

        return () => {
            window.removeEventListener('unhandledrejection', handleRejection);
            window.removeEventListener('error', handleWindowError);
        };
    }, [onError, PageComponent]);

    const errors = validationErrors.length > 0 ? validationErrors : loadError ? [loadError] : [];

    if (errors.length > 0) {
        return (
            <div className="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900 dark:bg-red-950">
                <h3 className="text-sm font-semibold text-red-800 dark:text-red-200">Erro no preview codegen</h3>
                <ul className="mt-2 list-disc space-y-1 pl-5 text-sm text-red-700 dark:text-red-300">
                    {errors.map((error) => (
                        <li key={error}>{error}</li>
                    ))}
                </ul>
                {fixing && <p className="mt-2 text-xs text-red-600">Corrigindo automaticamente…</p>}
            </div>
        );
    }

    if (loading || !PageComponent) {
        return (
            <div className="rounded-lg border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-900">
                <p className="text-sm text-gray-500">Compilando e carregando a tela gerada pela IA...</p>
            </div>
        );
    }

    return (
        <PreviewErrorBoundary key={`${pageId}-${fileSignature}`} onError={onError} fixing={fixing}>
            <Suspense
                fallback={
                    <div className="rounded-lg border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-900">
                        <p className="text-sm text-gray-500">Renderizando...</p>
                    </div>
                }
            >
                <ThemeProvider>
                    <div
                        className="min-h-0 flex-1 overflow-x-hidden overflow-y-auto"
                        data-construtor-preview-scroll
                        data-construtor-page-root=""
                    >
                        <PageComponent />
                    </div>
                </ThemeProvider>
            </Suspense>
        </PreviewErrorBoundary>
    );
}
