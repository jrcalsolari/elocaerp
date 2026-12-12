import ListRecordLink from '@/Components/ListRecordLink';
import ModuleListPage from '@/Components/ModuleListPage';
import SpecListAssistant from '@/Components/Ai/SpecListAssistant';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import StatusBadge from '@/Components/StatusBadge';
import TableRowActions from '@/Components/TableRowActions';
import TableRowActionsMenu from '@/Components/TableRowActionsMenu';
import { ICONS } from '@/config/icons';
import { ListModalOverlay, useIndexWorkspaceModal } from '@/Components/ListModalOverlay';
import FiscalDocumentShowPanel from '@/Pages/Fiscal/Documents/Partials/FiscalDocumentShowPanel';
import { useFiscalDocumentActions } from '@/hooks/useFiscalDocumentActions';
import { fiscalDocumentStatusLabels, fiscalDocumentStatusTones, fiscalDocumentTypeLabels } from '@/config/constants';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { useCallback, useMemo } from 'react';
import { formatMoney } from '@/utils/money';

import FiscalEmissionSetupAlert from '@/Components/Fiscal/FiscalEmissionSetupAlert';
import { fiscalScreenItems } from '@/Pages/Fiscal/Partials/FiscalScreenLinks';
import { logisticsDashboardAside, logisticsDashboardTop } from '@/Pages/Operation/Partials/LogisticsScreenLinks';

const listOnly = ['items', 'filters', 'tqlSchema', 'fieldLabels', 'modalProps', 'kanban', 'summary', 'valueSummary'];

function buildColumns(openShow, buildMenuItems) {
    return [
        {
            key: 'number',
            label: 'Número',
            sortable: true,
            render: (row) => (
                <ListRecordLink onClick={() => openShow(row)}>
                    {row.number || '—'}
                </ListRecordLink>
            ),
        },
        { key: 'type', label: 'Tipo', sortable: true, render: (row) => fiscalDocumentTypeLabels[row.type] ?? row.type },
        { key: 'status', label: 'Situação', sortable: true, render: (row) => (
            <StatusBadge entityType="fiscal_document" value={row.status} labels={fiscalDocumentStatusLabels} tones={fiscalDocumentStatusTones} />
        ) },
        {
            key: 'access_key',
            label: 'Chave de acesso',
            defaultVisible: false,
            render: (row) => row.access_key || '—',
        },
        {
            key: 'partner',
            label: 'Parceiro',
            defaultVisible: false,
            render: (row) => row.partner?.name ?? '—',
        },
        {
            key: 'branch',
            label: 'Filial',
            defaultVisible: false,
            render: (row) => row.branch?.name ?? '—',
        },
        {
            key: 'document',
            label: 'Documento comercial',
            defaultVisible: false,
            render: (row) => row.document?.number ?? '—',
        },
        {
            key: 'issue_date',
            label: 'Emissão',
            sortable: true,
            render: (row) => formatDate(row.issue_date),
        },
        {
            key: 'subtotal',
            money: true,
            label: 'Subtotal',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.subtotal),
        },
        {
            key: 'tax_total',
            money: true,
            label: 'Impostos',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatMoney(row.tax_total),
        },
        { key: 'total', money: true, label: 'Total', sortable: true, render: (row) => formatMoney(row.total) },
        {
            key: 'created_at',
            label: 'Cadastrado em',
            sortable: true,
            defaultVisible: false,
            render: (row) => formatDateTime(row.created_at),
        },
        {
            key: 'actions',
            label: '',
            render: (row) => (
                <div className="flex items-center gap-1">
                    <TableRowActions
                        extraActions={[
                            {
                                key: 'show',
                                icon: ICONS.show,
                                label: 'Visualizar',
                                onClick: () => openShow(row),
                            },
                        ]}
                    />
                    <TableRowActionsMenu items={buildMenuItems(row)} />
                </div>
            ),
        },
    ];
}

export default function Index({ items, filters, tqlSchema, fieldLabels, modalProps = null, valueSummary = null, kanban = null, dashboard = null, exportConfig = null }) {
    const { modal, openModal, closeModal } = useIndexWorkspaceModal(['modalProps']);
    const openShow = useCallback((row) => openModal('show-fiscal', row.id), [openModal]);
    const showModalProps = modal?.type === 'show-fiscal' ? modalProps : null;
    const showTitle = showModalProps?.fiscalDocument?.number
        ? `Documento fiscal — ${showModalProps.fiscalDocument.number}`
        : 'Documento fiscal';

    const { buildMenuItems } = useFiscalDocumentActions();

    const cardActions = useCallback((row) => [
        {
            key: 'show',
            icon: ICONS.show,
            label: 'Visualizar',
            placement: 'inline',
            onClick: () => openShow(row),
        },
        ...buildMenuItems(row).map((item) => ({
            ...item,
            placement: 'menu',
            tone: item.key === 'cancel' || item.key === 'inutilize' ? 'danger' : item.tone,
        })),
    ], [buildMenuItems, openShow]);

    const columns = useMemo(() => buildColumns(openShow, buildMenuItems), [openShow, buildMenuItems]);

    return (
        <>
            <ModuleListPage
                exportConfig={exportConfig}
                title="Documentos fiscais"
                subtitle="Visão consolidada para monitoramento. Fature vendas, compras e O.S. nos respectivos módulos."
                columns={columns}
                paginator={items}
                filters={filters}
                listOnly={listOnly}
                valueSummary={valueSummary}
                search
                searchPlaceholder="Buscar número ou chave..."
                tqlSchema={tqlSchema}
                fieldLabels={fieldLabels}
                listStorageKey="list-columns-fiscal-documents"
                kanban={kanban}
                kanbanEnabled
                kanbanEntity="fiscal_document"
                kanbanAmountKey="total"
                cardActions={cardActions}
                onCardClick={openShow}
                onRowClick={openShow}
                emptyTitle="Nenhum documento fiscal"
                aside={logisticsDashboardAside(dashboard, 'w-full')}
                asideLayout="grid"
                topContent={(
                    <>
                        <FiscalEmissionSetupAlert className="mb-4" />
                        {logisticsDashboardTop(dashboard, { filters, listOnly })}
                    </>
                )}
                moreActions={fiscalScreenItems('fiscal.documents.index')}
            />

            <ListModalOverlay
                modal={modal?.type === 'show-fiscal' ? modal : null}
                modalProps={showModalProps}
                when="show-fiscal"
                title={showTitle}
                recordKey="fiscalDocument"
                size="fullscreen"
                onClose={closeModal}
            >
                {(props, onClose) => <FiscalDocumentShowPanel {...props} onClose={onClose} />}
            </ListModalOverlay>
            <SpecListAssistant
                route="fiscal.documents.index"
                recordType="fiscal_document"
                recordId={modal?.type === 'show-fiscal' ? modal?.recordId : null}
                entityType="fiscal_document"
                title="Assistente de documentos fiscais"
                subtitle="Consultar notas e faturas"
                suggestions={['Quantas notas foram rejeitadas este mês?', 'Qual o total de NFS-e emitidas no mês?', 'Mostre os documentos por situação']}
                emptyHint="Pergunte sobre notas por tipo, situação, período ou valor, ou peça para filtrar a listagem."
                search={filters?.search ?? ''}
                tql={filters?.tql ?? ''}
                onApplyFilter={(tql) => reloadListData({ tql, search: filters?.search ?? '', page: 1 }, listOnly)}
                onReloadList={() => reloadListData(filters, listOnly)}
                onOpenRecord={(id) => openModal('show-fiscal', id)}
                columnStorageKey="list-columns-fiscal-documents"
                tableColumns={columns}
            />
        </>
    );
}
