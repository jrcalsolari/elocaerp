import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import FullscreenModal from '@/Components/FullscreenModal';
import ModalLoadingState from '@/Components/ModalLoadingState';
import {
    ListCreateModalOverlay,
    modalRecordReady,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import { useConfirm } from '@/Components/ConfirmDialog';
import PrimaryButton from '@/Components/PrimaryButton';
import ConstrutorConnectionsPanel from '@/Pages/Construtor/Partials/ConstrutorConnectionsPanel';
import ConstrutorPageCreateForm from '@/Pages/Construtor/Partials/ConstrutorPageCreateForm';
import { ConstrutorStudio } from '@/Pages/Construtor/Studio';
import { useWorkspaceTabs } from '@/contexts/WorkspaceTabsContext';
import { useListQuery } from '@/hooks/useListQuery';
import { buildCrudActionsColumn } from '@/utils/listActions';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { formatDateTime } from '@/utils/datetime';
import { Head, router } from '@inertiajs/react';
import { useCallback, useMemo, useRef, useState } from 'react';

function pageStatusBadge(status) {
    const published = status === 'published';

    return {
        label: published ? 'Publicado' : 'Rascunho',
        className: published
            ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-300'
            : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    };
}

function PageNameCell({ page }) {
    const icon = page.icon || 'table';

    return (
        <div className="flex min-w-0 items-center gap-3">
            <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                <i className={`fa-solid fa-${icon}`} aria-hidden />
            </span>
            <div className="min-w-0">
                <p className="truncate font-medium text-gray-900 dark:text-gray-100">{page.name}</p>
                {page.description && (
                    <p className="truncate text-xs text-gray-500 dark:text-gray-400">{page.description}</p>
                )}
            </div>
        </div>
    );
}

export default function Index({
    pages,
    filters = {},
    suggestions = [],
    connections = null,
    connectionFilters = null,
    canManageConnections = false,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal([
        'modalProps',
        'connections',
        'connectionFilters',
    ]);
    const [search, setSearch] = useState(filters.search || '');
    const [createNameDraft, setCreateNameDraft] = useState('');
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, [
        'pages',
        'filters',
        'modalProps',
    ]);
    const confirm = useConfirm();
    const { openTab } = useWorkspaceTabs();

    const openCreatePage = useCallback(
        (name = '') => {
            setCreateNameDraft(name);
            openCreate();
        },
        [openCreate],
    );

    const openStudio = useCallback(
        (page) => {
            openModal('studio', page.id);
        },
        [openModal],
    );

    const openConnections = useCallback(() => {
        openModal('connections');
    }, [openModal]);

    const applyFilters = () => {
        fetchList({ search, page: 1 });
    };

    const confirmDelete = useCallback(
        async (page) => {
            const accepted = await confirm({
                title: 'Excluir tela?',
                message: 'Esta ação não pode ser desfeita.',
                confirmLabel: 'Excluir',
            });

            if (!accepted) {
                return;
            }

            router.delete(route('construtor.pages.destroy', page.id), {
                preserveScroll: true,
            });
        },
        [confirm],
    );

    const actionsColumn = useMemo(
        () =>
            buildCrudActionsColumn({
                onEdit: openStudio,
                onDelete: confirmDelete,
                extraActions: (page) =>
                    page.status === 'published'
                        ? [
                              {
                                  key: 'open',
                                  icon: 'arrow-up-right-from-square',
                                  label: 'Abrir tela publicada',
                                  onClick: () =>
                                      openTab({
                                          route: 'construtor.pages.show',
                                          title: page.menu_label || page.name,
                                          icon: page.icon || 'table',
                                          tabKey: `construtor.page.${page.slug}`,
                                          href: route('construtor.pages.show', page.slug),
                                      }),
                              },
                          ]
                        : [],
            }),
        [confirmDelete, openStudio, openTab],
    );

    const columns = useMemo(
        () => [
            {
                key: 'name',
                label: 'Tela',
                sortable: true,
                render: (page) => <PageNameCell page={page} />,
            },
            {
                key: 'status',
                label: 'Status',
                sortable: true,
                render: (page) => {
                    const badge = pageStatusBadge(page.status);

                    return (
                        <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${badge.className}`}>
                            {badge.label}
                        </span>
                    );
                },
            },
            {
                key: 'menu_section',
                label: 'Menu',
                sortable: true,
                render: (page) => page.menu_section || '—',
            },
            {
                key: 'menu_label',
                label: 'Rótulo no menu',
                sortable: true,
                defaultVisible: false,
                render: (page) => page.menu_label || page.name,
            },
            {
                key: 'updated_at',
                label: 'Atualizado em',
                sortable: true,
                render: (page) => formatDateTime(page.updated_at),
            },
            actionsColumn,
        ],
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);
    const showSuggestions = (pages?.total ?? 0) === 0 && !search.trim();

    const studioModalProps = modal?.type === 'studio' ? modalProps : null;
    const studioPropsCacheRef = useRef(null);

    if (studioModalProps?.page) {
        studioPropsCacheRef.current = studioModalProps;
    }

    if (modal?.type !== 'studio') {
        studioPropsCacheRef.current = null;
    }

    const studioProps = studioModalProps?.page
        ? studioModalProps
        : modal?.type === 'studio'
          ? studioPropsCacheRef.current
          : null;
    const studioReady = modal?.type === 'studio' && modalRecordReady(modal, studioProps, 'page');
    const createModalProps = modal?.type === 'create' ? modalProps : null;
    const connectionsReady = modal?.type === 'connections' && connections !== null;

    return (
        <>
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        searchPlaceholder="Buscar telas..."
                        columns={columns}
                        storageKey="list-columns-construtor"
                        onColumnsChange={setVisibleColumns}
                        moreActions={canManageConnections ? [
                            { key: 'connections', icon: 'plug', label: 'Conexões', onClick: openConnections },
                        ] : null}
                        actions={
                            <>
                                <PrimaryButton
                                    type="button"
                                    icon="wand-magic-sparkles"
                                    data-tour="construtor-new-page"
                                    onClick={() => openCreatePage()}
                                >
                                    Nova tela
                                </PrimaryButton>
                            </>
                        }
                    />
                }
            >
                <Head title="Construtor de telas" />

                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={pages}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    onRowClick={openStudio}
                    emptyState={{
                        icon: 'wand-magic-sparkles',
                        title: showSuggestions ? 'Crie a primeira tela no Construtor de telas' : 'Nenhuma tela encontrada',
                        message: showSuggestions
                            ? 'Descreva o que precisa — dashboards, listas ou formulários — e a IA monta a tela com os dados e permissões do ERP.'
                            : 'Ajuste a busca ou crie uma nova tela.',
                        actionLabel: showSuggestions ? 'Nova tela' : undefined,
                        onAction: showSuggestions ? () => openCreatePage() : undefined,
                        children: showSuggestions ? (
                            <div className="mt-6 w-full max-w-lg" data-tour="construtor-suggestions">
                                {suggestions.length > 0 && (
                                    <>
                                        <p className="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                            Sugestões para começar
                                        </p>
                                        <div className="mt-3 flex flex-wrap justify-center gap-2">
                                            {suggestions.map((suggestion) => (
                                                <button
                                                    key={suggestion}
                                                    type="button"
                                                    onClick={() => openCreatePage(suggestion)}
                                                    className="rounded-full border border-indigo-200 bg-indigo-50 px-3 py-1.5 text-xs font-medium text-indigo-700 transition hover:bg-indigo-100 dark:border-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-300 dark:hover:bg-indigo-950"
                                                >
                                                    {suggestion}
                                                </button>
                                            ))}
                                        </div>
                                    </>
                                )}
                                {canManageConnections && (
                                    <p className="mt-4 text-xs text-gray-500 dark:text-gray-400">
                                        Precisa de dados de fora do ERP?{' '}
                                        <button
                                            type="button"
                                            onClick={openConnections}
                                            className="font-medium text-indigo-600 hover:text-indigo-500 dark:text-indigo-300"
                                        >
                                            Cadastre uma conexão
                                        </button>
                                        .
                                    </p>
                                )}
                            </div>
                        ) : null,
                    }}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { record: null }}
                title="Nova tela"
                size="md"
                onClose={closeModal}
            >
                {(_props, onClose) => (
                    <ConstrutorPageCreateForm initialName={createNameDraft} onCancel={onClose} />
                )}
            </ListCreateModalOverlay>

            {modal?.type === 'studio' && !studioReady && (
                <ModalLoadingState title="Construtor de telas" onClose={closeModal} tourOverlay="edit" />
            )}

            {studioReady && (
                <FullscreenModal show onClose={closeModal} zIndex={220}>
                    <div className="flex h-full min-h-0 flex-col" data-tour-surface="overlay" data-tour-overlay="edit">
                        <ConstrutorStudio key={studioProps.page.id} {...studioProps} onClose={closeModal} />
                    </div>
                </FullscreenModal>
            )}

            {modal?.type === 'connections' && !connectionsReady && (
                <ModalLoadingState title="Conexões externas" onClose={closeModal} tourOverlay="edit" />
            )}

            {connectionsReady && (
                <FullscreenModal show onClose={closeModal} zIndex={210}>
                    <div className="flex h-full min-h-0 flex-col" data-tour-surface="overlay" data-tour-overlay="edit">
                        <ConstrutorConnectionsPanel
                            connections={connections}
                            connectionFilters={connectionFilters ?? {}}
                            onClose={closeModal}
                        />
                    </div>
                </FullscreenModal>
            )}
        </>
    );
}
