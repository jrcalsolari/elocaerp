import { formatQty } from '@/utils/quantity';
import StatusBadge from '@/Components/StatusBadge';
import {
    RecordShowHero,
    ShowDetailField,
    ShowFieldGrid,
    ShowLayout,
    ShowNotice,
    ShowSection,
    ShowSummaryList,
    ShowTable,
    themeFromStatus,
} from '@/Components/RecordShow';
import { formatMoney } from '@/utils/money';
import { formatDate } from '@/utils/datetime';

/**
 * QA2-COM-038: detalhe de negociação e proposta, somente leitura. Não usa o painel de locação
 * (aprovar contrato, andamento físico, cancelar locação), que não vale para estes documentos.
 */
export default function PipelineDocumentShowPanel({ document = null, typeLabel = 'Documento', statusLabel = null }) {
    if (!document) {
        return null;
    }

    const customerParty = document.parties?.find((party) => party.role === 'customer' || party.role === 'client');
    const items = document.items ?? [];
    const expired = Boolean(document.valid_until) && String(document.valid_until).slice(0, 10) < new Date().toISOString().slice(0, 10);

    return (
        <div className="space-y-5">
            <RecordShowHero
                theme={themeFromStatus(document.status)}
                eyebrow={typeLabel}
                eyebrowIcon="handshake"
                title={document.number || typeLabel}
                subtitle={customerParty?.partner?.name ?? 'Cliente não informado'}
                badge={<StatusBadge label={statusLabel ?? document.status} size="lg" />}
                amount={formatMoney(document.total)}
                amountLabel="Total"
                amountHint={document.valid_until ? `Válida até ${formatDate(document.valid_until)}` : null}
                facts={[
                    { label: 'Emissão', icon: 'calendar', value: formatDate(document.issue_date) },
                    { label: 'Validade', icon: 'hourglass-half', value: formatDate(document.valid_until) },
                    { label: 'Itens', icon: 'boxes-stacked', value: String(items.length) },
                ]}
                actions={[]}
            />

            <ShowNotice tone={expired ? 'warning' : 'info'}>
                {expired
                    ? `${typeLabel} vencida: renove a validade antes de converter.`
                    : `${typeLabel} em consulta. As mudanças de situação deste documento ainda não estão disponíveis nesta tela.`}
            </ShowNotice>

            <ShowLayout
                aside={(
                    <ShowSection title="Valores" icon="coins">
                        <ShowSummaryList
                            items={[
                                { label: 'Subtotal', value: formatMoney(document.subtotal) },
                                { label: 'Desconto', value: formatMoney(document.discount) },
                                { label: 'Frete', value: formatMoney(document.freight_amount) },
                                { label: 'Total', value: formatMoney(document.total), emphasize: true },
                            ]}
                        />
                    </ShowSection>
                )}
            >
                {items.length > 0 && (
                    <ShowSection title="Itens" icon="boxes-stacked" count={items.length} flush>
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
                )}

                <ShowSection title="Dados gerais" icon="circle-info">
                    <ShowFieldGrid columns={3}>
                        <ShowDetailField label="Cliente" value={customerParty?.partner?.name} />
                        <ShowDetailField label="Filial" value={document.branch?.name} />
                        <ShowDetailField label="Emissão" value={formatDate(document.issue_date)} />
                        <ShowDetailField label="Validade" value={formatDate(document.valid_until)} />
                    </ShowFieldGrid>
                </ShowSection>

                {document.notes && (
                    <ShowSection title="Observações" icon="note-sticky">
                        <p className="whitespace-pre-wrap text-sm text-gray-700 dark:text-gray-200">{document.notes}</p>
                    </ShowSection>
                )}
            </ShowLayout>
        </div>
    );
}
