import { formatQty } from '@/utils/quantity';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowSection,
    ShowSummaryList,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import FormAlert from '@/Components/Form/FormAlert';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
    commercialDocumentTypeLabels,
    resolveCommercialIntent,
} from '@/config/constants';
import { useConfirm } from '@/Components/ConfirmDialog';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { formatMoney } from '@/utils/money';
import { formatDate, formatDateTime } from '@/utils/datetime';
import { commercialDocumentHref, openCommercialDocument } from '@/utils/commercialDocumentLink';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { reloadModalProps, reloadWorkspacePartial } from '@/utils/workspacePartialVisit';
import { router } from '@inertiajs/react';

const formatItemCount = (count) => (count === 1 ? '1 item' : `${count} itens`);

function groupQuotationItems(quotation) {
    const groups = { sale: [], rental: [], service: [] };

    (quotation.items ?? []).forEach((item) => {
        const intent = resolveCommercialIntent(item, item.product);
        groups[intent]?.push(item);
    });

    return groups;
}

function ItemGroupTable({ title, icon = 'boxes-stacked', items }) {
    if (!items.length) {
        return null;
    }

    return (
        <ShowSection title={title} icon={icon} count={items.length} flush>
            <ShowTable
                rows={items}
                columns={[
                    { key: 'product', label: 'Produto', render: (item) => <span className="font-medium">{item.product?.name ?? item.description ?? '—'}</span> },
                    { key: 'quantity', label: 'Qtd', align: 'end', render: (item) => formatQty(item.quantity) },
                    { key: 'unit_price', label: 'Unitário', align: 'end', render: (item) => formatMoney(item.unit_price) },
                    { key: 'total', label: 'Total', align: 'end', render: (item) => <span className="font-semibold">{formatMoney(item.total)}</span> },
                ]}
            />
        </ShowSection>
    );
}

export default function QuotationShowPanel({
    quotation,
    canEdit = false,
    canCancel = false,
    conversion = null,
    onEdit,
    onConvert,
    onClose,
}) {
    const confirm = useConfirm();
    const { open: openPrintPreview } = usePrintPreview();

    if (!quotation) {
        return null;
    }

    const customerParty = quotation.parties?.find(
        (party) => party.role === 'customer' || party.role === 'client',
    );
    const salespersonParty = quotation.parties?.find((party) => party.role === 'salesperson');
    const metadata = quotation.metadata ?? {};
    const groups = groupQuotationItems(quotation);
    const children = quotation.children ?? [];

    const reloadQuotation = () => {
        if (!quotation?.id) {
            return;
        }

        if (onClose) {
            reloadModalProps({ _modal: 'show-quotation', _record: quotation.id }, ['modalProps']);

            return;
        }

        reloadWorkspacePartial({}, ['modalProps']);
    };

    const handleEdit = () => {
        if (onEdit) {
            onEdit(quotation);
            return;
        }

        queueWorkspaceModal({
            routeName: 'commercial.quotations.index',
            type: 'edit-quotation',
            recordId: quotation.id,
        });
        router.visit(workspacePathname(route('commercial.quotations.index')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleConvert = () => {
        if (onConvert) {
            onConvert(quotation);
            return;
        }

        queueWorkspaceModal({
            routeName: 'commercial.quotations.index',
            type: 'convert-quotation',
            recordId: quotation.id,
        });
        router.visit(workspacePathname(route('commercial.quotations.index')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const handleCancel = async () => {
        const accepted = await confirm({
            title: 'Cancelar orçamento?',
            message: 'O orçamento será marcado como cancelado e permanecerá no histórico.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        router.post(
            route('commercial.documents.cancel', quotation.id),
            onClose && quotation?.id ? { _modal: 'show-quotation', _record: quotation.id } : {},
            {
                preserveScroll: true,
                onSuccess: reloadQuotation,
            },
        );
    };

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(quotation.status)}
                eyebrow="Orçamento"
                eyebrowIcon="file-invoice"
                title={quotation.number || 'Orçamento'}
                subtitle={customerParty?.partner?.name ?? 'Cliente não informado'}
                badge={(
                    <StatusBadge
                        entityType="quotation"
                        value={quotation.status}
                        labels={commercialDocumentStatusLabels}
                        tones={commercialDocumentStatusTones}
                        size="lg"
                    />
                )}
                meta={[
                    `Criado em ${formatDateTime(quotation.created_at)}`,
                    quotation.branch?.name,
                ]}
                amount={formatMoney(quotation.total)}
                amountLabel="Total"
                amountHint={quotation.valid_until ? `Válido até ${formatDate(quotation.valid_until)}` : null}
                facts={[
                    { label: 'Emissão', icon: 'calendar', value: formatDate(quotation.issue_date) },
                    { label: 'Validade', icon: 'hourglass-half', value: formatDate(quotation.valid_until) },
                    { label: 'Vendedor', icon: 'user-tie', value: salespersonParty?.partner?.name ?? '—' },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(quotation.items?.length ?? 0) },
                ]}
                actions={[
                    conversion?.can_convert && { key: 'convert', label: 'Converter', icon: 'shuffle', variant: 'primary', onClick: handleConvert },
                    canEdit && { key: 'edit', label: 'Editar', icon: 'pen-to-square', variant: conversion?.can_convert ? undefined : 'primary', onClick: handleEdit },
                    {
                        key: 'print',
                        label: 'Imprimir',
                        icon: 'print',
                        onClick: () => openPrintPreview(
                            absoluteRoute('commercial.documents.print', quotation.id),
                            `Orçamento — ${quotation.number ?? ''}`,
                        ),
                    },
                    canCancel && { key: 'cancel', label: 'Cancelar orçamento', icon: 'ban', variant: 'danger', onClick: handleCancel },
                ]}
            />

            {conversion?.block_reason && (
                <FormAlert tone="warning">{conversion.block_reason}</FormAlert>
            )}

            {conversion?.can_convert && conversion?.missing_fields && Object.keys(conversion.missing_fields).length > 0 && (
                <FormAlert tone="warning">
                    Para converter, complete: {Object.values(conversion.missing_fields).join(', ')}.
                </FormAlert>
            )}

            {conversion && (conversion.has_sale || conversion.has_rental) && quotation.status !== 'completed' && (
                <div className="grid gap-3 sm:grid-cols-2">
                    {conversion.has_sale && (
                        <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 dark:border-sky-900 dark:bg-sky-950/40">
                            <p className="text-xs font-medium uppercase tracking-wide text-sky-700 dark:text-sky-300">Vira pedido de venda</p>
                            <p className="mt-1 text-sm text-sky-900 dark:text-sky-100">
                                {formatItemCount((conversion.sale_count ?? 0) + (conversion.service_count ?? 0))} · {formatMoney(conversion.sale_total)}
                            </p>
                        </div>
                    )}
                    {conversion.has_rental && (
                        <div className="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 dark:border-amber-900 dark:bg-amber-950/40">
                            <p className="text-xs font-medium uppercase tracking-wide text-amber-700 dark:text-amber-300">Vira locação</p>
                            <p className="mt-1 text-sm text-amber-900 dark:text-amber-100">
                                {formatItemCount(conversion.rental_count ?? 0)} · {formatMoney(conversion.rental_total)}
                            </p>
                        </div>
                    )}
                </div>
            )}

            <ShowLayout
                aside={(
                    <>
                        <ShowSection title="Valores" icon="coins">
                            <ShowSummaryList
                                items={[
                                    { label: 'Subtotal', value: formatMoney(quotation.subtotal) },
                                    { label: 'Desconto', value: formatMoney(quotation.discount) },
                                    { label: 'Frete', value: formatMoney(quotation.freight_amount) },
                                    { label: 'Total', value: formatMoney(quotation.total), emphasize: true },
                                ]}
                            />
                        </ShowSection>

                        {children.length > 0 && (
                            <ShowSection title="Documentos gerados" icon="code-branch">
                                <ul className="space-y-2 text-sm">
                                    {children.map((child) => (
                                        <li key={child.id} className="flex items-center justify-between gap-3">
                                            <a
                                                href={commercialDocumentHref(child) ?? '#'}
                                                role="link"
                                                className="font-medium text-indigo-600 hover:underline dark:text-indigo-400"
                                                onClick={(event) => {
                                                    event.preventDefault();
                                                    openCommercialDocument(child);
                                                }}
                                            >
                                                {commercialDocumentTypeLabels[child.type] ?? child.type} {child.number}
                                            </a>
                                            <span className="tabular-nums text-gray-600 dark:text-gray-300">{formatMoney(child.total)}</span>
                                        </li>
                                    ))}
                                </ul>
                            </ShowSection>
                        )}
                    </>
                )}
            >
                <ItemGroupTable title="Itens de venda" items={groups.sale} />
                <ItemGroupTable title="Itens de locação" icon="key" items={groups.rental} />
                <ItemGroupTable title="Serviços" icon="screwdriver-wrench" items={groups.service} />

                <ShowSection title="Dados gerais" icon="circle-info">
                    <ShowFieldGrid columns={3}>
                        <ShowDetailField label="Cliente" value={customerParty?.partner?.name} />
                        <ShowDetailField label="Vendedor" value={salespersonParty?.partner?.name} />
                        <ShowDetailField label="Canal" value={quotation.sales_channel?.name ?? quotation.salesChannel?.name} />
                        <ShowDetailField label="Filial" value={quotation.branch?.name} />
                        <ShowDetailField label="Depósito" value={quotation.warehouse?.name} />
                        <ShowDetailField label="Emissão" value={formatDate(quotation.issue_date)} />
                        <ShowDetailField label="Validade" value={formatDate(quotation.valid_until)} />
                        {conversion?.has_rental && (
                            <ShowDetailField
                                label="Período da locação"
                                value={`${formatDate(quotation.start_date)} — ${formatDate(quotation.end_date)}`}
                            />
                        )}
                        <ShowDetailField label="Forma de pagamento" value={metadata.payment_method} />
                    </ShowFieldGrid>
                </ShowSection>

                {(quotation.notes || metadata.intro_text || metadata.internal_notes) && (
                    <ShowSection title="Observações" icon="note-sticky">
                        <div className="space-y-3 text-sm text-gray-700 dark:text-gray-200">
                            {metadata.intro_text && (
                                <p className="whitespace-pre-wrap">{metadata.intro_text}</p>
                            )}
                            {quotation.notes && (
                                <p className="whitespace-pre-wrap">{quotation.notes}</p>
                            )}
                            {metadata.internal_notes && (
                                <p className="whitespace-pre-wrap text-gray-500 dark:text-gray-400">
                                    Interno: {metadata.internal_notes}
                                </p>
                            )}
                        </div>
                    </ShowSection>
                )}
            </ShowLayout>
        </div>
    );
}
