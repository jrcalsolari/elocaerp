import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import FormModalLayout from '@/Layouts/FormModalLayout';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';

const PrintPreviewContext = createContext(null);

/** Acima do studio fullscreen (z-index 220) para pré-visualização HTML/PDF. */
export const STUDIO_PRINT_PREVIEW_Z_INDEX = 320;

/**
 * A pré-visualização é aberta a partir de outros modais (ciclo de faturamento, título, documento):
 * fica sempre acima do modal mais alto aberto, nunca atrás dele.
 */
function stackedZIndex(minimum) {
    if (typeof document === 'undefined') {
        return minimum;
    }

    let top = 0;

    document.querySelectorAll('[role="dialog"]').forEach((dialog) => {
        for (let element = dialog; element && element !== document.body; element = element.parentElement) {
            const zIndex = Number.parseInt(window.getComputedStyle(element).zIndex, 10);

            if (!Number.isNaN(zIndex)) {
                top = Math.max(top, zIndex);
            }
        }
    });

    return Math.max(minimum, top + 10);
}

export function absoluteRoute(routeName, params = undefined) {
    const path = route(routeName, params);

    if (/^https?:\/\//i.test(path)) {
        return path;
    }

    return `${window.location.origin}${path.startsWith('/') ? path : `/${path}`}`;
}

export function toAbsoluteUrl(url) {
    if (!url) {
        return null;
    }

    if (/^https?:\/\//i.test(url) || /^data:/i.test(url)) {
        return url;
    }

    return `${window.location.origin}${url.startsWith('/') ? url : `/${url}`}`;
}

export function usePrintPreview() {
    const ctx = useContext(PrintPreviewContext);

    if (!ctx) {
        throw new Error('usePrintPreview deve ser usado dentro de PrintPreviewProvider.');
    }

    return ctx;
}

export function isPdfUrl(url) {
    if (!url) {
        return false;
    }

    try {
        const parsed = new URL(url, window.location.origin);

        return parsed.searchParams.get('format') === 'pdf' || /\.pdf(?:$|\?)/i.test(parsed.pathname);
    } catch {
        return String(url).includes('format=pdf');
    }
}

/** Garante `format=pdf` na URL de pré-visualização (impressões PrintLayout). */
export function toPdfPreviewUrl(url) {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url, window.location.origin);
        parsed.searchParams.set('format', 'pdf');

        return parsed.toString();
    } catch {
        const join = String(url).includes('?') ? '&' : '?';

        return `${url}${join}format=pdf`;
    }
}

/** Remove `format=pdf` para voltar à pré-visualização HTML. */
export function toHtmlPreviewUrl(url) {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url, window.location.origin);
        parsed.searchParams.delete('format');

        return parsed.toString();
    } catch {
        return String(url).replace(/([?&])format=pdf(&|$)/, (_, p1, p2) => (p2 === '&' ? p1 : '')).replace(/\?$/, '');
    }
}

/** Adiciona embed=1 para ocultar chrome interno (ex.: botão Imprimir) dentro do iframe da modal. */
export function withEmbedParam(url) {
    if (!url) {
        return null;
    }

    try {
        const parsed = new URL(url, window.location.origin);
        parsed.searchParams.set('embed', '1');

        return parsed.toString();
    } catch {
        const join = String(url).includes('?') ? '&' : '?';

        return `${url}${join}embed=1`;
    }
}

export function PrintPreviewProvider({ children }) {
    const [preview, setPreview] = useState({
        show: false,
        url: null,
        title: 'Visualizar',
        zIndex: 200,
    });

    const open = useCallback((url, title = 'Visualizar', options = {}) => {
        const absolute = toAbsoluteUrl(url);
        if (!absolute) {
            return;
        }

        setPreview({
            show: true,
            url: withEmbedParam(absolute),
            title: title || 'Visualizar',
            zIndex: options.zIndex ?? stackedZIndex(200),
        });
    }, []);

    const close = useCallback(() => {
        setPreview({ show: false, url: null, title: 'Visualizar', zIndex: 200 });
    }, []);

    const value = useMemo(() => ({ open, close }), [open, close]);

    return (
        <PrintPreviewContext.Provider value={value}>
            {children}
            <PrintPreviewModal
                show={preview.show}
                title={preview.title}
                url={preview.url}
                zIndex={preview.zIndex}
                onClose={close}
            />
        </PrintPreviewContext.Provider>
    );
}

export default function PrintPreviewModal({
    show = false,
    title = 'Visualizar',
    url = null,
    zIndex = 200,
    onClose,
}) {
    const iframeRef = useRef(null);
    const [copied, setCopied] = useState(false);
    const [viewUrl, setViewUrl] = useState(url);
    const [unavailable, setUnavailable] = useState(false);

    useEffect(() => {
        setViewUrl(url);
        setCopied(false);
        setUnavailable(false);
    }, [url, show]);

    // QA2-COM-046: página de pendência (data-print-unavailable) não oferece Imprimir, PDF nem link.
    const handleFrameLoad = () => {
        try {
            const body = iframeRef.current?.contentDocument?.body;
            setUnavailable(Boolean(body?.dataset?.printUnavailable));
        } catch {
            setUnavailable(false);
        }
    };

    if (!show || !url || !viewUrl) {
        return null;
    }

    const pdf = isPdfUrl(viewUrl);
    const pdfUrl = toPdfPreviewUrl(url);
    const htmlUrl = toHtmlPreviewUrl(url);

    const handlePrint = () => {
        const frame = iframeRef.current?.contentWindow;
        if (!frame) {
            return;
        }

        try {
            frame.focus();
            frame.print();
        } catch {
            // PDF viewers / cross-origin may block; user can use the viewer toolbar.
        }
    };

    const handleCopyLink = async () => {
        try {
            await navigator.clipboard.writeText(viewUrl);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setCopied(false);
        }
    };

    const handleOpenPdf = () => {
        if (pdfUrl) {
            setViewUrl(pdfUrl);
        }
    };

    const handleOpenHtml = () => {
        if (htmlUrl) {
            setViewUrl(htmlUrl);
        }
    };

    return (
        <FormModalLayout
            title={title}
            icon={pdf ? 'file-pdf' : 'receipt'}
            onClose={onClose}
            zIndex={zIndex}
            tourOverlay="show"
            mainClassName="flex min-h-0 flex-col overflow-hidden p-0"
            headerActions={
                <div className="flex items-center gap-2">
                    <SecondaryButton type="button" icon="link" onClick={handleCopyLink} disabled={unavailable}>
                        {copied ? 'Link copiado' : 'Copiar link'}
                    </SecondaryButton>
                    {pdf ? (
                        <SecondaryButton type="button" icon="eye" onClick={handleOpenHtml} disabled={unavailable}>
                            Visualizar HTML
                        </SecondaryButton>
                    ) : (
                        <SecondaryButton type="button" icon="file-pdf" onClick={handleOpenPdf} disabled={unavailable}>
                            PDF
                        </SecondaryButton>
                    )}
                    <PrimaryButton type="button" icon="print" onClick={handlePrint} disabled={unavailable}>
                        Imprimir
                    </PrimaryButton>
                </div>
            }
        >
            <iframe
                ref={iframeRef}
                key={viewUrl}
                src={viewUrl}
                onLoad={handleFrameLoad}
                title={typeof title === 'string' ? title : 'Documento para impressão'}
                className="min-h-0 w-full flex-1 border-0 bg-white"
            />
        </FormModalLayout>
    );
}
