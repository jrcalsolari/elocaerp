import ListRecordLink from '@/Components/ListRecordLink';
import { RecordShowHero, ShowSection, ShowSummaryList, ShowTable } from '@/Components/RecordShow';
import { absoluteRoute, usePrintPreview } from '@/Components/PrintPreviewModal';
import { pdvPrintPreviewOptions } from '@/Pages/Platform/Pdv/pdvZIndex';
import { router } from '@inertiajs/react';
import { formatMoney } from '@/utils/money';

const sectionValueLabels = {
    received: 'Recebido',
    paid: 'Pago',
    open: 'Em aberto',
    total: 'Total',
    cash: 'Dinheiro',
};

const sectionIcons = {
    opening: 'door-open',
    sales: 'cart-shopping',
    returns: 'rotate-left',
    supply: 'circle-plus',
    withdrawal: 'circle-minus',
};

function SectionTable({ title, icon, data }) {
    if (!data) {
        return null;
    }

    return (
        <ShowSection title={title} icon={icon}>
            <ShowSummaryList
                items={Object.entries(data).map(([key, value]) => ({
                    label: sectionValueLabels[key] ?? key,
                    value: typeof value === 'number' ? formatMoney(value) : value,
                    emphasize: key === 'total',
                }))}
            />
        </ShowSection>
    );
}

export default function SessionShowPanel({
    session,
    summary,
    isActiveSession = false,
    onOpenTerminal,
    onOpenCashOps,
}) {
    const { open: openPrintPreview } = usePrintPreview();
    const sales = summary?.sales ?? [];

    if (!session) {
        return (
            <p className="text-sm text-gray-500 dark:text-gray-400">
                Turno não encontrado ou ainda carregando.
            </p>
        );
    }

    const isOpen = session.status === 'open';

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={isOpen ? 'open' : 'paid'}
                eyebrow={isOpen ? 'Caixa aberto' : 'Caixa fechado'}
                eyebrowIcon="cash-register"
                title={session.branch?.name || 'Sessão de caixa'}
                subtitle={session.financial_account?.name}
                amount={formatMoney(summary?.expected_cash_balance)}
                amountLabel="Saldo esperado"
                facts={[
                    { label: 'Vendas', icon: 'receipt', value: String(sales.length) },
                    { label: 'Formas de pagamento', icon: 'credit-card', value: String(summary?.payment_breakdown?.length ?? 0) },
                ]}
                actions={isActiveSession && isOpen ? [
                    { key: 'sell', label: 'Vender', icon: 'cart-shopping', variant: 'primary', onClick: onOpenTerminal },
                    { key: 'cash-ops', label: 'Operações de caixa', icon: 'money-bill-transfer', onClick: onOpenCashOps },
                ] : null}
            />

            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                <SectionTable title="Abertura de caixa" icon={sectionIcons.opening} data={summary?.sections?.opening} />
                <SectionTable title="Vendas de produtos" icon={sectionIcons.sales} data={summary?.sections?.sales} />
                <SectionTable title="Devolução de vendas" icon={sectionIcons.returns} data={summary?.sections?.returns} />
                <SectionTable title="Reforços" icon={sectionIcons.supply} data={summary?.sections?.supply} />
                <SectionTable title="Sangrias" icon={sectionIcons.withdrawal} data={summary?.sections?.withdrawal} />
            </div>

            <ShowSection title="Vendas da sessão" icon="receipt" count={sales.length || null} flush>
                <ShowTable
                    rows={sales}
                    empty="Nenhuma venda registrada nesta sessão."
                    columns={[
                        { key: 'number', label: 'Número', render: (sale) => <span className="font-medium">{sale.number}</span> },
                        { key: 'total', label: 'Total', align: 'end', render: (sale) => formatMoney(sale.total) },
                        {
                            key: 'actions',
                            label: 'Ações',
                            align: 'end',
                            render: (sale) => (
                                <>
                                    <ListRecordLink
                                        onClick={() => openPrintPreview(
                                            absoluteRoute('platform.pdv.sales.receipt', sale.id),
                                            `Recibo — ${sale.number}`,
                                            pdvPrintPreviewOptions,
                                        )}
                                    >
                                        Recibo
                                    </ListRecordLink>
                                    {' · '}
                                    <ListRecordLink
                                        onClick={() => router.visit(route('platform.pdv.sales.return', sale.id))}
                                    >
                                        Devolver
                                    </ListRecordLink>
                                </>
                            ),
                        },
                    ]}
                />
            </ShowSection>

            <ShowSection title="Formas de pagamento" icon="credit-card" flush>
                <ShowTable
                    rows={summary?.payment_breakdown ?? []}
                    getKey={(row) => row.payment_method}
                    empty="Nenhum pagamento nesta sessão."
                    columns={[
                        { key: 'payment_method', label: 'Forma', render: (row) => <span className="font-medium">{row.payment_method}</span> },
                        { key: 'paid', label: 'Pago/Recebido', align: 'end', render: (row) => formatMoney(row.paid) },
                        { key: 'open', label: 'Em aberto', align: 'end', render: (row) => formatMoney(row.open) },
                        { key: 'total', label: 'Total', align: 'end', render: (row) => <span className="font-semibold">{formatMoney(row.total)}</span> },
                    ]}
                />
            </ShowSection>
        </div>
    );
}
