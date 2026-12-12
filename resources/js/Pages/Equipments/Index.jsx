import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import ListRecordLink from '@/Components/ListRecordLink';
import {
    ListCreateModalOverlay,
    ListEditModalOverlay,
    ListModalOpenButton,
    ListModalOverlay,
    useIndexWorkspaceModal,
} from '@/Components/ListModalOverlay';
import AssetForm from '@/Pages/Assets/Partials/AssetForm';
import AssetShowPanel from '@/Pages/Assets/Partials/AssetShowPanel';
import EquipmentCharts from '@/Pages/Equipments/Partials/EquipmentCharts';
import EquipmentHighlights from '@/Pages/Equipments/Partials/EquipmentHighlights';
import EquipmentSummaryCards from '@/Pages/Equipments/Partials/EquipmentSummaryCards';
import { useCrudListPage } from '@/hooks/useCrudListPage';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { assetStatusBadgeToneClass, assetStatusLabel } from '@/utils/assetStatus';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useMemo } from 'react';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'summary', 'charts', 'highlights', 'modalProps', 'assetStatusCatalog'];

function availabilityTone(percent) {
    if (percent >= 70) {
        return 'bg-emerald-500';
    }

    if (percent >= 40) {
        return 'bg-amber-400';
    }

    return 'bg-rose-500';
}

function EquipmentCell({ row, onOpen }) {
    const subtitle = [row.serial_number || row.asset_tag, row.manufacturer, row.model].filter(Boolean).join(' · ');

    return (
        <span className="flex min-w-[14rem] items-center gap-3">
            {row.image_url ? (
                <img src={row.image_url} alt="" className="h-10 w-10 shrink-0 rounded-lg object-cover" />
            ) : (
                <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-slate-400 dark:bg-slate-800">
                    <i className="fa-solid fa-truck-pickup text-sm" aria-hidden />
                </span>
            )}
            <span className="min-w-0">
                <ListRecordLink onClick={onOpen}>{row.product?.name || '—'}</ListRecordLink>
                {subtitle && <span className="mt-0.5 block truncate text-xs text-slate-400">{subtitle}</span>}
            </span>
        </span>
    );
}

export default function Index({
    items,
    filters,
    tqlSchema,
    fieldLabels,
    summary = {},
    charts = {},
    highlights = {},
    assetStatusCatalog = [],
    modalProps = null,
}) {
    const { modal, openCreate, openModal, closeModal } = useIndexWorkspaceModal(listOnly);
    const searching = Boolean(filters.search);

    const { actionsColumn, bulkActionsBar, tableSelectionProps } = useCrudListPage({
        rows: items?.data ?? [],
        openModal,
        destroyRoute: (id) => route('products.equipments.destroy', id),
        bulkDestroyRoute: route('products.equipments.bulk-destroy'),
        entityLabel: 'equipamento',
    });

    const applyCard = (key) => {
        reloadListData({
            summary_card: filters.summary_card === key ? null : key,
            page: 1,
        }, listOnly);
    };

    const columns = useMemo(() => [
        {
            key: 'product',
            label: 'Equipamento',
            render: (row) => <EquipmentCell row={row} onOpen={() => openModal('show', row.id)} />,
        },
        {
            key: 'code',
            label: 'Código',
            render: (row) => row.code || row.serial_number || '—',
        },
        {
            key: 'category',
            label: 'Categoria',
            render: (row) => row.category_name || '—',
        },
        {
            key: 'branch',
            label: 'Filial',
            render: (row) => row.branch?.name ?? '—',
        },
        {
            key: 'availability',
            label: 'Disponibilidade',
            render: (row) => {
                const percent = Number(row.availability_percent ?? 0);

                return (
                    <span className="flex min-w-[7.5rem] items-center gap-2">
                        <span className="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                            <span className={`block h-full rounded-full ${availabilityTone(percent)}`} style={{ width: `${percent}%` }} />
                        </span>
                        <span className="w-9 text-right text-xs tabular-nums text-slate-500">{percent}%</span>
                    </span>
                );
            },
        },
        {
            key: 'next_reservation',
            label: 'Próxima reserva',
            render: (row) => {
                if (!row.next_reservation?.date) {
                    return '—';
                }

                const days = Number(row.next_reservation.in_days ?? 0);

                return (
                    <span>
                        <span className="block">{formatDate(row.next_reservation.date)}</span>
                        <span className="text-xs text-slate-400">
                            {days <= 0 ? 'hoje' : `em ${days} ${days === 1 ? 'dia' : 'dias'}`}
                        </span>
                    </span>
                );
            },
        },
        {
            key: 'status',
            label: 'Status',
            sortable: true,
            render: (row) => (
                <span className={`rounded-full px-2 py-0.5 text-xs ${assetStatusBadgeToneClass(row.status)}`}>
                    {assetStatusLabel(row.status, assetStatusCatalog)}
                </span>
            ),
        },
        {
            key: 'serial_number',
            label: 'Nº série',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.serial_number || '—',
        },
        {
            key: 'asset_tag',
            label: 'Patrimônio',
            sortable: true,
            defaultVisible: false,
            render: (row) => row.asset_tag || '—',
        },
        {
            key: 'warehouse',
            label: 'Depósito',
            defaultVisible: false,
            render: (row) => row.warehouse?.name ?? '—',
        },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        actionsColumn,
    ], [actionsColumn, assetStatusCatalog, openModal]);

    const showTitle = modalProps?.record?.serial_number
        ? `${modalProps.record.product?.name ?? modalProps.product?.name ?? 'Equipamento'} — ${modalProps.record.serial_number}`
        : 'Equipamento';

    return (
        <>
            <ModuleListPage
                title="Equipamentos"
                columns={columns}
                paginator={items}
                paginatorKey="items"
                filters={filters}
                listOnly={listOnly}
                search
                searchPlaceholder="Buscar por série ou patrimônio..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-equipments-v2"
                bulkActions={bulkActionsBar}
                tableSelectionProps={tableSelectionProps}
                onRowClick={(row) => openModal('show', row.id)}
                headerActions={<ListModalOpenButton onClick={openCreate}>Novo equipamento</ListModalOpenButton>}
                emptyTitle={searching ? `Nenhum resultado para “${filters.search}”` : 'Nenhum equipamento'}
                emptyDescription="Cadastre unidades físicas com número de série para locação."
                emptyActionLabel="Novo equipamento"
                onEmptyAction={openCreate}
                aside={(
                    <EquipmentHighlights
                        highlights={highlights}
                        onShowMaintenance={() => applyCard('maintenance')}
                    />
                )}
                topContent={(
                    <>
                        <EquipmentSummaryCards summary={summary} filters={filters} onApply={applyCard} />
                        <EquipmentCharts charts={charts} />
                    </>
                )}
            />

            <ListCreateModalOverlay
                modal={modal}
                modalProps={modal?.type === 'create' && modalProps?.record == null ? modalProps : null}
                title="Novo equipamento"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <AssetForm
                        {...props}
                        standalone
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListCreateModalOverlay>

            <ListEditModalOverlay
                modal={modal}
                modalProps={modal?.type === 'edit' ? modalProps : null}
                title="Editar equipamento"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => (
                    <AssetForm
                        {...props}
                        standalone
                        product={props.product ?? props.record?.product}
                        onCancel={onClose}
                        onSuccess={onClose}
                    />
                )}
            </ListEditModalOverlay>

            <ListModalOverlay
                modal={modal}
                when="show"
                modalProps={modal?.type === 'show' ? modalProps : null}
                title={showTitle}
                size="fullscreen"
                recordKey="record"
                onClose={closeModal}
            >
                {(props) => (
                    <AssetShowPanel
                        {...props}
                        product={props.product}
                        assetStatusCatalog={assetStatusCatalog}
                        listReloadExtras={{ summary_card: filters.summary_card }}
                    />
                )}
            </ListModalOverlay>
            <SpecListAssistant
                route="products.equipments.index"
                recordType="asset"
                recordId={modal?.type === 'show' ? modal?.recordId : null}
                entityType="asset"
                title="Assistente de equipamentos"
                subtitle="Consultar equipamentos e situação"
                suggestions={['Quantos equipamentos estão locados?', 'Quais equipamentos estão em manutenção?', 'Mostre os equipamentos por situação']}
                emptyHint="Pergunte sobre equipamentos por situação, produto, depósito ou filial."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('show', id)}
                columnStorageKey="list-columns-equipments-v2"
                tableColumns={columns}
            />
        </>
    );
}
