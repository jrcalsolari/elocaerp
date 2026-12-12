import Icon from '@/Components/Icon';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { saveReportLastFilters } from '@/utils/reportHubStorage';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';
import { useEffect, useRef } from 'react';

const FORMAT_LABELS = { xlsx: 'Excel', csv: 'CSV', pdf: 'PDF' };

function attachmentKey(item) {
    return `${item.messageId ?? ''}:${item.type}:${item.route ?? item.url ?? ''}:${item.report_id ?? ''}`;
}

/**
 * Botões gerados pela GIA: baixar arquivo (URL pré-assinada do bucket temporário) e
 * abrir tela/relatório no workspace. Telas e relatórios abrem sozinhos atrás do overlay.
 */
export default function CockpitVoiceAttachments({ attachments = [], onShowScreen }) {
    const { openTab } = useWorkspaceTabs();
    const openedRef = useRef(new Set());

    const openAttachment = (item) => {
        if (item.type === 'open_report') {
            saveReportLastFilters(item.report_id, item.filters ?? {});
            const href = route(item.route, { hub: item.hub, report: item.report_id });
            openTab({ route: item.route, href });
            router.visit(workspacePathname(href), { preserveState: false });

            return;
        }

        openTab({ route: item.route, title: item.label, icon: item.icon });
        router.visit(workspacePathname(route(item.route)), {
            preserveState: false,
            onSuccess: () => {
                if (item.params && Object.keys(item.params).length > 0) {
                    reloadListData(item.params);
                }
            },
        });
    };

    useEffect(() => {
        attachments
            .filter((item) => item.type === 'open_screen' || item.type === 'open_report')
            .forEach((item) => {
                const key = attachmentKey(item);

                if (openedRef.current.has(key)) {
                    return;
                }

                openedRef.current.add(key);

                try {
                    openAttachment(item);
                } catch {
                    // rota indisponível no front: o botão continua visível para tentar de novo
                }
            });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [attachments]);

    if (!attachments.length) {
        return null;
    }

    return (
        <div className="flex w-full max-w-lg flex-col gap-2 px-2" data-testid="gia-attachments">
            {attachments.map((item) => {
                if (item.type === 'download') {
                    return (
                        <a
                            key={attachmentKey(item)}
                            href={item.url}
                            download={item.filename}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-left text-white transition hover:bg-white/15"
                        >
                            <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-500/20 text-emerald-200">
                                <Icon name={item.format === 'pdf' ? 'file-pdf' : 'file-excel'} />
                            </span>
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-medium">{item.label}</span>
                                <span className="block text-xs text-white/60">
                                    {FORMAT_LABELS[item.format] ?? item.format} · {item.rows} linha(s) · link temporário
                                </span>
                            </span>
                            <span className="inline-flex items-center gap-1 rounded-full bg-emerald-500 px-3 py-1.5 text-xs font-semibold text-white">
                                <Icon name="download" /> Baixar
                            </span>
                        </a>
                    );
                }

                return (
                    <button
                        key={attachmentKey(item)}
                        type="button"
                        onClick={() => {
                            openAttachment(item);
                            onShowScreen?.();
                        }}
                        className="flex items-center gap-3 rounded-2xl border border-white/15 bg-white/10 px-4 py-3 text-left text-white transition hover:bg-white/15"
                    >
                        <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-500/25 text-indigo-200">
                            <Icon name={item.type === 'open_report' ? 'chart-column' : (item.icon || 'window-maximize')} />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-sm font-medium">{item.label}</span>
                            <span className="block truncate text-xs text-white/60">
                                {item.type === 'open_report' ? 'Relatório aberto com os filtros pedidos' : (item.params?.tql ? `Filtro: ${item.params.tql}` : item.path)}
                            </span>
                        </span>
                        <span className="inline-flex items-center gap-1 rounded-full bg-indigo-500 px-3 py-1.5 text-xs font-semibold text-white">
                            Ver tela
                        </span>
                    </button>
                );
            })}
        </div>
    );
}
