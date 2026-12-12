import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import FullscreenModal from '@/Components/FullscreenModal';
import ModalLoadingState from '@/Components/ModalLoadingState';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    modalRecordReady,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import ProductLabelForm from '@/Pages/Settings/ProductLabels/Partials/ProductLabelForm';
import LabelPrintModal from '@/Pages/Settings/ProductLabels/Partials/LabelPrintModal';
import ProductLabelListAssistant from '@/Components/Ai/ProductLabelListAssistant';
import LabelStudio from '@/Pages/Settings/ProductLabels/Studio/LabelStudio';
import { presetLabel } from '@/Pages/Settings/ProductLabels/paperPresets';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useRef, useState } from 'react';

export default function Index({
    labels,
    filters,
    paperPresets,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['labels', 'filters', 'modalProps', 'paperPresets']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const [printModal, setPrintModal] = useState(null);
    const [studioShowSheet, setStudioShowSheet] = useState(false);

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: labels?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.product-labels.destroy', id),
        bulkDestroyRoute: route('settings.product-labels.bulk-destroy'),
        entityLabel: 'modelo',
        extraActions: (row) => [
            {
                key: 'designer',
                label: 'Designer',
                icon: 'object-group',
                onClick: () => {
                    setStudioShowSheet(Number(row.columns) > 1);
                    openModal('studio', row.id);
                },
            },
            {
                key: 'print',
                label: 'Imprimir',
                icon: 'print',
                onClick: () => setPrintModal({ labelId: row.id }),
            },
        ],
    });

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true, render: (row) => <span className="font-medium">{row.name}</span> },
            {
                key: 'paper_preset',
                label: 'Papel',
                sortable: true,
                render: (row) => presetLabel(row.paper_preset),
            },
            {
                key: 'grid',
                label: 'Grade',
                render: (row) => `${row.columns}×${row.rows}`,
            },
            {
                key: 'is_default',
                label: 'Padrão',
                sortable: true,
                render: (row) => (row.is_default ? 'Sim' : '—'),
            },
            {
                key: 'active',
                label: 'Ativo',
                sortable: true,
                render: (row) => (row.active ? 'Sim' : 'Não'),
            },
            {
                key: 'created_at',
                label: 'Cadastrado em',
                sortable: true,
                defaultVisible: false,
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const formProps = { paperPresets };
    const createModalProps = modal?.type === 'create' ? { ...formProps, record: null } : null;
    const editModalProps = modal?.type === 'edit' ? { ...formProps, ...modalProps } : null;
    const studioModalProps = modal?.type === 'studio' ? modalProps : null;
    const studioPropsCacheRef = useRef(null);

    if (studioModalProps?.label) {
        studioPropsCacheRef.current = studioModalProps;
    }

    if (modal?.type !== 'studio') {
        studioPropsCacheRef.current = null;
    }

    const studioProps = studioModalProps?.label
        ? studioModalProps
        : (modal?.type === 'studio' ? studioPropsCacheRef.current : null);
    const studioReady = modal?.type === 'studio' && modalRecordReady(
        modal,
        studioProps,
        'label',
    );

    return (
        <>
            <Head title="Etiquetas de produto" />
            <AppShell
                header={
                    <ListPageHeader
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-product-labels"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo modelo</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={labels}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'tags',
                        title: 'Nenhum modelo de etiqueta',
                        message: 'Cadastre um modelo e personalize o layout no designer.',
                        actionLabel: 'Novo modelo',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay modal={modal} modalProps={createModalProps ?? { ...formProps, record: null }} title="Novo modelo de etiqueta" size="md" onClose={closeModal}>
                {(props) => <ProductLabelForm {...props} onCancel={closeModal} />}
            </ListCreateModalOverlay>

            <ListEditModalOverlay modal={modal} modalProps={editModalProps} title="Editar modelo" size="md" onClose={closeModal}>
                {(props, onClose) => <ProductLabelForm {...props} onCancel={onClose} onSuccess={onClose} />}
            </ListEditModalOverlay>

            {modal?.type === 'studio' && ! studioReady && (
                <ModalLoadingState title="Designer de etiqueta" onClose={closeModal} tourOverlay="edit" />
            )}

            {studioReady && (
                <FullscreenModal show onClose={closeModal} zIndex={220}>
                    <div className="flex h-full min-h-0 flex-col" data-tour-surface="overlay" data-tour-overlay="edit">
                    <LabelStudio
                        key={studioProps.label.id}
                        {...studioProps}
                        initialShowSheet={studioShowSheet}
                        onClose={closeModal}
                    />
                    </div>
                </FullscreenModal>
            )}

            <ProductLabelListAssistant
                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onReloadList={applyFilters}
                onOpenStudio={(labelId, options = {}) => {
                    setStudioShowSheet(Boolean(options.show_sheet ?? options.showSheet));
                    openModal('studio', labelId);
                }}
                onCloseStudio={() => closeModal()}
            />

            <LabelPrintModal
                show={!!printModal}
                defaultProductLabelId={printModal?.labelId ?? null}
                productLabels={productLabels}
                printConfigs={printConfigs}
                labelFieldCatalog={labelFieldCatalog}
                onClose={() => setPrintModal(null)}
            />
        </>
    );
}
