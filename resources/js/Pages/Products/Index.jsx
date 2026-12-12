import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import { resolveVisibleMoneyTotals } from '@/Components/ListMoneySummaryCards';
import ListPageHeader from '@/Components/ListPageHeader';
import { filterColumns } from '@/Components/ListPageToolbar';
import PrimaryButton from '@/Components/PrimaryButton';
import { ICONS } from '@/config/icons';
import { controlModeLabels, statusBadge } from '@/config/constants';
import { formatNcmCode } from '@/utils/ncm';
import { useCompanyModules } from '@/hooks/useCompanyModules';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadModalProps, useWorkspaceModal } from '@/hooks/useWorkspaceModal';
import { useListQuery } from '@/hooks/useListQuery';
import ProductListAssistant from '@/Components/Ai/ProductListAssistant';
import ProductListModals from '@/Pages/Products/Partials/ProductListModals';
import LabelPrintModal from '@/Pages/Settings/ProductLabels/Partials/LabelPrintModal';
import SecondaryButton from '@/Components/SecondaryButton';
import { defaultVisibleColumnKeys } from '@/utils/listColumns';
import { Head } from '@inertiajs/react';
import { formatDateTime } from '@/utils/datetime';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

/** Colunas que só fazem sentido com certos módulos da empresa (basta um). */
const COLUMN_MODULES = {
    ncm: ['nfe', 'nfce', 'nfse'],
    default_tax_group: ['nfe', 'nfce', 'nfse'],
    stock_min: ['stock'],
    stock_max: ['stock'],
};

function productsEmptyMessage(companyModules) {
    const goals = [
        companyModules.has('sales') ? 'vender' : null,
        companyModules.has('rentals') ? 'locar' : null,
        companyModules.has('stock') ? 'controlar estoque' : null,
        companyModules.has(['service_orders', 'tickets', 'field']) ? 'atender' : null,
    ].filter(Boolean);

    if (goals.length === 0) {
        return 'Cadastre os produtos que sua empresa usa no dia a dia.';
    }

    const list = goals.length === 1 ? goals[0] : `${goals.slice(0, -1).join(', ')} e ${goals[goals.length - 1]}`;

    return `Cadastre produtos para ${list}.`;
}

export default function Index({
    products,
    filters,
    tqlSchema,
    fieldLabels,
    productFormProps,
    valueSummary = null,
    modalProps = null,
    exportConfig = null,
    productLabels = [],
    printConfigs = [],
    labelFieldCatalog = { product: [], asset: [] },
    assets = null,
    assetFilters = {},
    assetTqlSchema = null,
    assetFieldLabels = {},
    assetWarehouses = [],
    assetBranches = [],
    assetTypes = [],
    assetRequiredFields = [],
    assetCustomFieldDefinitions = [],
    assetStatusCatalog = [],
    assetModalProps = null,
    relatedModalProps = null,
    assetRelatedTabs = [],
    assetInitialTab = null,
    ...pageRelatedTabProps
}) {
    const [search, setSearch] = useState(filters.search || '');
    const [localTql, setLocalTql] = useState(filters.tql || '');
    const [labelsModalOpen, setLabelsModalOpen] = useState(false);
    const { modal, openModal, closeModal } = useWorkspaceModal();
    const { sort, direction, sortBy, goToPage, setPerPage, fetchList, loading } = useListQuery(filters, ['products', 'filters', 'valueSummary']);

    const applyFilters = () => {
        fetchList({ search, tql: localTql, page: 1 });
    };

    const handleOpenModal = (type, recordId = null) => {
        openModal(type, recordId);

        if (type === 'create') {
            return;
        }

        reloadModalProps(
            { _modal: type, _record: recordId },
            [
                'modalProps',
                'assets',
                'assetFilters',
                'assetTqlSchema',
                'assetFieldLabels',
                'assetWarehouses',
                'assetBranches',
                'assetTypes',
                'assetRequiredFields',
                'assetCustomFieldDefinitions',
                'assetStatusCatalog',
                'assetModalProps',
                'productLabels',
                'printConfigs',
                'labelFieldCatalog',
            ],
        );
    };

    const { actionsColumn, bulkActionsBar, tableSelectionProps, selection } = useCrudListPage({
        rows: products?.data ?? [],
        openModal: (type, id) => handleOpenModal(type, id),
        destroyRoute: (id) => route('products.destroy', id),
        bulkDestroyRoute: route('products.bulk-destroy'),
        entityLabel: 'produto',
    });

    const companyModules = useCompanyModules();

    const allColumns = useMemo(() => [
        {
            key: 'name',
            label: 'Produto',
            sortable: true,
            render: (row) => <span className="font-medium">{row.name}</span>,
        },
        {
            key: 'sku',
            label: 'SKU',
            sortable: true,
            render: (row) => row.sku || '—',
        },
        {
            key: 'description',
            label: 'Descrição',
            defaultVisible: false,
            render: (row) => row.description || '—',
        },
        {
            key: 'unit',
            label: 'Unidade',
            defaultVisible: false,
            render: (row) => row.unit || '—',
        },
        {
            key: 'gtin',
            label: 'GTIN',
            defaultVisible: false,
            render: (row) => row.gtin || '—',
        },
        {
            key: 'ncm',
            label: 'NCM',
            defaultVisible: false,
            render: (row) => (row.ncm?.code ? formatNcmCode(row.ncm.code) : '—'),
        },
        {
            key: 'sale_price',
            money: true,
            label: 'Preço',
            sortable: true,
            render: (row) => formatMoney(row.sale_price),
        },
        {
            key: 'cost_price',
            money: true,
            label: 'Preço de custo',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.cost_price),
        },
        {
            key: 'stock_min',
            label: 'Estoque mínimo',
            sortable: true,
            defaultVisible: false,
            render: (row) => (row.stock_min != null ? Number(row.stock_min).toLocaleString('pt-BR') : '—'),
        },
        {
            key: 'stock_max',
            label: 'Estoque máximo',
            sortable: true,
            defaultVisible: false,
            render: (row) => (row.stock_max != null ? Number(row.stock_max).toLocaleString('pt-BR') : '—'),
        },
        {
            key: 'control_mode',
            label: 'Controle',
            render: (row) => controlModeLabels[row.control_mode] ?? row.control_mode,
        },
        {
            key: 'category',
            label: 'Categoria',
            render: (row) => row.category?.name ?? '—',
        },
        {
            key: 'default_tax_group',
            label: 'Grupo tributário',
            defaultVisible: false,
            render: (row) => row.defaultTaxGroup?.name ?? row.default_tax_group?.name ?? '—',
        },
        {
            key: 'status',
            label: 'Situação',
            sortable: true,
            render: (row) => {
                const badge = statusBadge(row.status);
                return (
                    <span className={`rounded-full px-2 py-0.5 text-xs ${badge.className}`}>
                        {badge.label}
                    </span>
                );
            },
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) =>
                formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn]);

    const columns = useMemo(
        () => allColumns.filter((column) => !COLUMN_MODULES[column.key] || companyModules.has(COLUMN_MODULES[column.key])),
        [allColumns, companyModules],
    );

    const [visibleColumns, setVisibleColumns] = useState(() => defaultVisibleColumnKeys(columns));
    const displayColumns = filterColumns(columns, visibleColumns);
    const selectedProducts = useMemo(
        () => (products?.data ?? []).filter((row) => selection.ids.includes(row.id)),
        [products?.data, selection.ids],
    );

    const bulkBar = selection.count > 0 ? (
        <div className="flex flex-wrap items-center gap-2">
            {bulkActionsBar}
            <SecondaryButton type="button" icon="tags" onClick={() => setLabelsModalOpen(true)}>
                Gerar etiquetas
            </SecondaryButton>
        </div>
    ) : null;

    const activeModalProps = modal?.type === 'create' ? productFormProps : modalProps;

    return (
        <>
            <Head title="Produtos" />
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
                        storageKey="list-columns-products"
                        exportConfig={exportConfig}
                        exportFilters={{ search, tql: localTql }}
                        onColumnsChange={setVisibleColumns}
                        bulkActions={bulkBar}
                        actions={
                            <PrimaryButton type="button" icon={ICONS.create} onClick={() => handleOpenModal('create')}>
                                Novo produto
                            </PrimaryButton>
                        }
                    />
                }
            >
                <DataTable
                    loading={loading}
                    columns={displayColumns}
                    paginator={products}
                    columnTotals={resolveVisibleMoneyTotals(valueSummary, displayColumns)}
                    totalsCount={valueSummary?.count}
                    totalsCountLabel={valueSummary?.count_label}
                    sort={sort}
                    direction={direction}
                    onSort={sortBy}
                    onPageChange={goToPage}
                    onPerPageChange={setPerPage}
                    emptyState={{
                        icon: 'box',
                        title: 'Nenhum produto encontrado',
                        message: productsEmptyMessage(companyModules),
                        actionLabel: 'Novo produto',
                        onAction: () => handleOpenModal('create'),
                    }}
                    {...tableSelectionProps}
                />
            </AppShell>

            <ProductListModals
                modal={modal}
                modalProps={activeModalProps}
                onClose={closeModal}
                pageRelatedTabProps={pageRelatedTabProps}
                relatedModalProps={relatedModalProps}
                assetRelatedTabs={assetRelatedTabs}
                assetInitialTab={assetInitialTab}
                assets={assets}
                assetFilters={assetFilters}
                assetTqlSchema={assetTqlSchema}
                assetFieldLabels={assetFieldLabels}
                assetWarehouses={assetWarehouses}
                assetBranches={assetBranches}
                assetTypes={assetTypes}
                assetRequiredFields={assetRequiredFields}
                assetCustomFieldDefinitions={assetCustomFieldDefinitions}
                assetStatusCatalog={assetStatusCatalog}
                assetModalProps={assetModalProps}
                productLabels={productLabels}
                printConfigs={printConfigs}
                labelFieldCatalog={labelFieldCatalog}
            />

            <LabelPrintModal
                show={labelsModalOpen}
                sourceType="product"
                products={selectedProducts}
                productLabels={productLabels}
                printConfigs={printConfigs.filter((config) => config.source_type === 'product')}
                labelFieldCatalog={labelFieldCatalog}
                onClose={() => setLabelsModalOpen(false)}
            />

            <ProductListAssistant
                recordId={modal?.recordId ?? null}
                visibleColumnKeys={visibleColumns}
                search={search}
                tql={localTql}
                onApplyFilter={(tql) => {
                    setLocalTql(tql);
                    fetchList({ search, tql, page: 1 });
                }}
                onReloadList={() => fetchList({ search, tql: localTql, page: 1 })}
                onOpenRecord={(id) => handleOpenModal('edit', id)}
            />
        </>
    );
}
