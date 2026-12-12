import Icon from '@/Components/Icon';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowNotice,
    ShowSection,
    ShowSummaryList,
    themeFromStatus,
} from '@/Components/RecordShow';
import { useConfirm } from '@/Components/ConfirmDialog';
import { usePermission } from '@/hooks/usePermission';
import { billingCycleStatusLabels, billingCycleStatusTones, commercialDocumentStatusLabels } from '@/config/constants';
import { openCommercialDocument } from '@/utils/commercialDocumentLink';
import { formatMoney } from '@/utils/money';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { queueWorkspaceModal } from '@/utils/pendingWorkspaceModal';
import { workspacePathname } from '@/utils/workspaceTabUrl';
import { router } from '@inertiajs/react';

const formatDate = (value) => (value ? new Date(`${value}T12:00:00`).toLocaleDateString('pt-BR') : '—');

const billingFrequencyLabels = {
    '1 day': 'Diário',
    '7 days': 'Semanal',
    '15 days': 'Quinzenal',
    '20 days': 'A cada 20 dias',
    '1 month': 'Mensal',
    '2 months': 'Bimestral',
    '3 months': 'Trimestral',
    '6 months': 'Semestral',
    '1 year': 'Anual',
};

export default function BillingCycleShowPanel({ cycle, siblingCycles = [], onClose }) {
    const confirm = useConfirm();
    const { can } = usePermission();
    const canInvoice = can('fiscal.billing.invoice');
    const { open: openPrintPreview } = usePrintPreview();

    if (!cycle) {
        return null;
    }

    const openRental = () => {
        if (cycle.document) {
            openCommercialDocument(cycle.document);
        }
    };

    const openTitle = () => {
        if (!cycle.financial_title?.id) {
            return;
        }

        queueWorkspaceModal({
            routeName: 'financial.titles.receivable',
            type: 'show-title',
            recordId: cycle.financial_title.id,
        });

        router.visit(workspacePathname(route('financial.titles.receivable')), {
            preserveState: true,
            preserveScroll: true,
        });
    };

    const generateInvoice = async () => {
        const accepted = await confirm({
            title: 'Faturar ciclo?',
            message: [
                `Ciclo ${cycle.cycle_number ?? ''}`.trim(),
                cycle.customer?.name ? `Cliente: ${cycle.customer.name}` : null,
                cycle.amount != null ? `Valor: ${formatMoney(cycle.amount)}` : null,
                '',
                'Gerar título financeiro deste ciclo?',
            ].filter((line) => line !== null).join('\n'),
            confirmLabel: 'Faturar',
            cancelLabel: 'Voltar',
            variant: 'primary',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.billing.generate', cycle.id), {}, { preserveScroll: true, onSuccess: onClose });
    };

    const emitNfse = async () => {
        const accepted = await confirm({
            title: 'Emitir NFS-e?',
            message: 'A nota será transmitida ao ADN para este ciclo de faturamento.',
            confirmLabel: 'Emitir NFS-e',
        });

        if (!accepted) {
            return;
        }

        router.post(route('fiscal.billing.emit-nfse', cycle.id), {}, { preserveScroll: true });
    };

    const reverseBilling = async () => {
        const accepted = await confirm({
            title: 'Estornar faturamento?',
            message: 'O título financeiro será cancelado. Se o boleto já foi remetido, será gerada solicitação de baixa no banco.',
            confirmLabel: 'Estornar',
        });

        if (! accepted) {
            return;
        }

        router.post(route('fiscal.billing.reverse', cycle.id), {}, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const printBoleto = () => {
        if (! cycle.financial_title?.id) {
            return;
        }

        openPrintPreview(
            absoluteRoute('financial.boletos.index', { ids: cycle.financial_title.id, print: 1 }),
            'Boleto',
        );
    };

    const isPending = cycle.status === 'pending';
    const isInvoiced = cycle.status === 'invoiced';
    const flowSteps = [
        { key: 'rental', label: cycle.document?.number ? `Locação ${cycle.document.number}` : 'Locação', state: 'done', onClick: cycle.document ? openRental : null },
        { key: 'cycle', label: `Ciclo ${cycle.cycle_number}`, state: isPending ? 'current' : 'done' },
        {
            key: 'title',
            label: cycle.financial_title?.id ? `Título ${formatMoney(cycle.financial_title.amount)}` : 'Título',
            state: cycle.financial_title?.id ? 'done' : 'pending',
            onClick: cycle.financial_title?.id ? openTitle : null,
        },
        {
            key: 'nfse',
            label: 'NFS-e',
            state: cycle.fiscal_document?.status === 'authorized' ? 'done' : cycle.fiscal_document ? 'current' : 'pending',
            badge: cycle.fiscal_document?.status
                ? <StatusBadge entityType="fiscal_document" value={cycle.fiscal_document.status} />
                : null,
        },
    ];

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(cycle.status)}
                eyebrow="Ciclo de faturamento"
                eyebrowIcon="calendar-days"
                title={`Ciclo ${cycle.cycle_number}`}
                subtitle={cycle.customer?.name || 'Sem cliente'}
                meta={[cycle.document?.number ? `Locação ${cycle.document.number}` : null, cycle.document?.branch?.name]}
                badge={<StatusBadge entityType="billing_cycle" value={cycle.status} labels={billingCycleStatusLabels} tones={billingCycleStatusTones} size="lg" />}
                amount={formatMoney(cycle.amount)}
                amountLabel="Valor do ciclo"
                amountHint={`Vencimento ${formatDate(cycle.due_date)}`}
                facts={[
                    { label: 'Período', icon: 'calendar', value: `${formatDate(cycle.period_start)} — ${formatDate(cycle.period_end)}` },
                    { label: 'Gerar em', icon: 'calendar-plus', value: formatDate(cycle.generate_date) },
                    { label: 'Vencimento', icon: 'calendar-check', value: formatDate(cycle.due_date) },
                    cycle.billing_frequency && {
                        label: 'Frequência',
                        icon: 'repeat',
                        value: billingFrequencyLabels[cycle.billing_frequency] ?? cycle.billing_frequency,
                    },
                ].filter(Boolean)}
                actions={[
                    canInvoice && cycle.billable && isPending && { key: 'invoice', label: 'Faturar', icon: 'file-invoice-dollar', variant: 'primary', onClick: generateInvoice },
                    isInvoiced && { key: 'nfse', label: 'Emitir NFS-e', icon: 'file-invoice', variant: 'primary', onClick: emitNfse },
                    isInvoiced && cycle.financial_title && { key: 'boleto', label: 'Imprimir boleto', icon: 'barcode', onClick: printBoleto },
                    cycle.document && { key: 'rental', label: 'Abrir locação', icon: 'key', menu: true, section: 'Ir para', onClick: openRental },
                    cycle.financial_title && { key: 'title', label: 'Abrir título', icon: 'wallet', menu: true, section: 'Ir para', onClick: openTitle },
                    isInvoiced && canInvoice && { key: 'reverse', label: 'Estornar faturamento', icon: 'rotate-left', variant: 'danger', onClick: reverseBilling },
                ]}
            />

            {!cycle.billable && cycle.blocking_reason && (
                <ShowNotice tone="warning" title="Faturamento bloqueado">{cycle.blocking_reason}</ShowNotice>
            )}

            <ShowLayout
                aside={siblingCycles.length > 0 ? (
                    <ShowSection title="Outros ciclos da locação" icon="layer-group" count={siblingCycles.length}>
                        <ShowSummaryList
                            items={siblingCycles.map((item) => ({
                                label: `Ciclo ${item.cycle_number}`,
                                value: `${formatDate(item.due_date)} · ${formatMoney(item.amount)}`,
                            }))}
                        />
                    </ShowSection>
                ) : null}
            >
                <ShowSection title="Mapa do faturamento" icon="diagram-project" description="Da locação à nota fiscal deste ciclo.">
                    <ol className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {flowSteps.map((step, index) => {
                            const tone = step.state === 'done'
                                ? 'border-emerald-200 bg-emerald-50/70 dark:border-emerald-900/60 dark:bg-emerald-950/30'
                                : step.state === 'current'
                                    ? 'border-indigo-200 bg-indigo-50/70 dark:border-indigo-900/60 dark:bg-indigo-950/30'
                                    : 'border-dashed border-gray-200 bg-gray-50/60 dark:border-gray-700 dark:bg-gray-800/30';
                            const Tag = step.onClick ? 'button' : 'div';

                            return (
                                <li key={step.key}>
                                    <Tag
                                        {...(step.onClick ? { type: 'button', onClick: step.onClick } : {})}
                                        className={`flex h-full w-full flex-col items-start gap-1 rounded-xl border p-3 text-left transition ${tone} ${step.onClick ? 'hover:shadow-sm' : ''}`}
                                    >
                                        <span className="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                            Etapa {index + 1}
                                        </span>
                                        <span className="text-sm font-semibold text-gray-900 dark:text-gray-100">{step.label}</span>
                                        {step.badge ?? (
                                            <span className="text-xs text-gray-500 dark:text-gray-400">
                                                {step.state === 'done' ? 'Concluído' : step.state === 'current' ? 'Em andamento' : 'Pendente'}
                                            </span>
                                        )}
                                        {step.onClick && (
                                            <span className="mt-1 inline-flex items-center gap-1 text-xs font-medium text-indigo-600 dark:text-indigo-400">
                                                Abrir <Icon name="arrow-right" className="text-[10px]" />
                                            </span>
                                        )}
                                    </Tag>
                                </li>
                            );
                        })}
                    </ol>
                </ShowSection>

                <ShowSection title="Datas e vínculos" icon="circle-info">
                    <ShowFieldGrid columns={3}>
                        <ShowDetailField label="Gerar em" icon="calendar-plus" value={formatDate(cycle.generate_date)} />
                        <ShowDetailField label="Vencimento" icon="calendar-check" value={formatDate(cycle.due_date)} />
                        <ShowDetailField label="Período" icon="calendar" value={`${formatDate(cycle.period_start)} — ${formatDate(cycle.period_end)}`} />
                        <ShowDetailField label="Filial" icon="building" value={cycle.document?.branch?.name} />
                        <ShowDetailField
                            label="Situação da locação"
                            icon="key"
                            value={cycle.document?.status ? (
                                <StatusBadge
                                    entityType="rental"
                                    value={cycle.document.status}
                                    labels={commercialDocumentStatusLabels}
                                    tones={{}}
                                />
                            ) : null}
                        />
                    </ShowFieldGrid>
                </ShowSection>
            </ShowLayout>
        </div>
    );
}
