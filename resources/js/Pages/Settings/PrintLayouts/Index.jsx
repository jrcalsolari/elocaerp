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
import PrintLayoutForm from '@/Pages/Settings/PrintLayouts/Partials/PrintLayoutForm';
import PrintLayoutStudio from '@/Pages/Settings/PrintLayouts/Studio/PrintLayoutStudio';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { useListQuery } from '@/hooks/useListQuery';
import { Head, router } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useRef, useState } from 'react';

const documentTypeLabels = {
    invoice: 'Fatura',
    receipt: 'Recibo',
    fiscal: 'Documento fiscal',
    boleto: 'Boleto',
    carne: 'Carnê',
    quotation: 'Orçamento',
    proposal: 'Proposta',
    rental: 'Locação',
    sale: 'Venda',
    purchase_order: 'Pedido de compra',
    service_order: 'Ordem de serviço',
    contract: 'Contrato',
    pdv_receipt: 'Recibo PDV (não fiscal)',
    shipment: 'Romaneio de envio',
};

export default function Index({
    layouts,
    filters,
    paperPresets,
    documentTypes = [],
    tqlSchema,
    fieldLabels,
    modalProps = null,
    exportConfig = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['layouts', 'filters', 'modalProps', 'paperPresets', 'documentTypes']);

    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');

    const applyFilters = () => fetchList({ search, tql: localTql, page: 1 });

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: layouts?.data ?? [],
        openModal,
        destroyRoute: (id) => route('settings.print-layouts.destroy', id),
        bulkDestroyRoute: route('settings.print-layouts.bulk-destroy'),
        entityLabel: 'layout',
        extraActions: (row) => [
            {
                key: 'designer',
                label: 'Designer',
                icon: 'object-group',
                onClick: () => openModal('studio', row.id),
            },
            {
                key: 'duplicate',
                label: 'Duplicar',
                icon: 'copy',
                onClick: () => router.post(route('settings.print-layouts.duplicate', row.id)),
            },
            ...(!row.is_default ? [{
                key: 'default',
                label: 'Definir padrão',
                icon: 'star',
                onClick: () => router.post(route('settings.print-layouts.set-default', row.id)),
            }] : []),
            {
                key: 'restore',
                label: 'Restaurar padrão',
                icon: 'rotate-left',
                onClick: () => router.post(route('settings.print-layouts.restore-preset', row.id)),
            },
        ],
    });

    const paperLabels = useMemo(
        () => Object.fromEntries((paperPresets ?? []).map((preset) => [preset.key, preset.label])),
        [paperPresets],
    );

    const columns = useMemo(
        () => [
            { key: 'name', label: 'Nome', sortable: true, render: (row) => <span className="font-medium">{row.name}</span> },
            {
                key: 'document_type',
                label: 'Tipo',
                sortable: true,
                labels: documentTypeLabels,
            },
            {
                key: 'paper_preset',
                label: 'Papel',
                sortable: true,
                render: (row) => paperLabels[row.paper_preset] ?? row.paper_preset ?? '—',
            },
            {
                key: 'is_default',
                label: 'Padrão',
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
                label: 'Cadastrado',
                sortable: true,
                render: (row) => formatDateTime(row.created_at),
            },
            actionsColumn,
        ],
        [actionsColumn, paperLabels],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);

    const createModalProps = modal?.type === 'create' ? { record: null } : null;
    const editModalProps = modal?.type === 'edit' ? modalProps : null;
    const studioModalProps = modal?.type === 'studio' ? modalProps : null;
    const studioPropsCacheRef = useRef(null);

    if (studioModalProps?.layout) {
        studioPropsCacheRef.current = studioModalProps;
    }

    if (modal?.type !== 'studio') {
        studioPropsCacheRef.current = null;
    }

    const studioProps = studioModalProps?.layout
        ? studioModalProps
        : (modal?.type === 'studio' ? studioPropsCacheRef.current : null);
    const studioReady = modal?.type === 'studio' && modalRecordReady(
        modal,
        studioProps,
        'layout',
    );

    return (
        <>
            <Head title="Layouts de impressão" />
            <AppShell
                header={
                    <ListPageHeader
                        exportConfig={exportConfig}
                        search={search}
                        onSearchChange={setSearch}
                        onApply={applyFilters}
                        loading={loading}
                        tqlSchema={tqlSchema}
                        fieldLabels={fieldLabels}
                        tql={localTql}
                        onTqlChange={setLocalTql}
                        columns={columns}
                        storageKey="list-columns-print-layouts"
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkActionsBar}
                        actions={
                            <ListModalOpenButton onClick={openCreate}>Novo layout</ListModalOpenButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={layouts}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'print',
                        title: 'Nenhum layout',
                        message: 'Crie um layout ou aguarde os modelos padrão serem provisionados.',
                        actionLabel: 'Novo layout',
                        onAction: openCreate,
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ListCreateModalOverlay
                modal={modal}
                modalProps={createModalProps ?? { record: null, paperPresets, documentTypes }}
                title="Novo layout de impressão"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PrintLayoutForm
                        {...props}
                        paperPresets={paperPresets}
                        documentTypes={documentTypes}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={editModalProps}
                title="Editar layout"
                size="md"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <PrintLayoutForm
                        {...props}
                        paperPresets={paperPresets}
                        documentTypes={documentTypes}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListEditModalOverlay>

            {modal?.type === 'studio' && ! studioReady && (
                <ModalLoadingState title="Designer de layout" onClose={closeModal} tourOverlay="edit" />
            )}

            {studioReady && (
                <FullscreenModal show onClose={closeModal} zIndex={220}>
                    <div className="flex h-full min-h-0 flex-col" data-tour-surface="overlay" data-tour-overlay="edit">
                    <PrintLayoutStudio
                        key={studioProps.layout.id}
                        {...studioProps}
                        onClose={closeModal}
                    />
                    </div>
                </FullscreenModal>
            )}
        </>
    );
}
