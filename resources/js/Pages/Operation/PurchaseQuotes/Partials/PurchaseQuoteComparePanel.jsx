import CurrencyInput from '@/Components/Form/CurrencyInput';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import DangerButton from '@/Components/DangerButton';
import StatusBadge from '@/Components/StatusBadge';
import {
    commercialDocumentStatusLabels,
    commercialDocumentStatusTones,
} from '@/config/constants';
import { useConfirm } from '@/Components/ConfirmDialog';
import { router, useForm } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import { formatMoney } from '@/utils/money';

export default function PurchaseQuoteComparePanel({ quote, supplierQuotes = {}, onClose }) {
    const confirm = useConfirm();
    const [selectedSupplierId, setSelectedSupplierId] = useState('');
    const suppliers = quote?.parties?.filter((party) => party.role === 'supplier') ?? [];
    const isLocked = quote?.status === 'cancelled' || quote?.status === 'completed';
    const { data, setData, post, processing } = useForm({
        supplier_quotes: supplierQuotes,
    });

    const matrix = useMemo(() => {
        const items = quote?.items ?? [];

        return items.map((item) => ({
            item,
            quotes: suppliers.map((party) => {
                const partnerId = party.partner_id;
                const entry = data.supplier_quotes?.[partnerId]?.items?.[item.product_id] ?? {};

                return {
                    partnerId,
                    partnerName: party.partner?.name ?? partnerId,
                    unitPrice: entry.unit_price ?? '',
                    rejected: entry.rejected ?? false,
                };
            }),
        }));
    }, [quote, suppliers, data.supplier_quotes]);

    if (!quote) {
        return null;
    }

    const updateQuotePrice = (partnerId, productId, unitPrice) => {
        setData('supplier_quotes', {
            ...data.supplier_quotes,
            [partnerId]: {
                ...(data.supplier_quotes[partnerId] ?? { items: {}, rejected: false }),
                items: {
                    ...(data.supplier_quotes[partnerId]?.items ?? {}),
                    [productId]: {
                        ...(data.supplier_quotes[partnerId]?.items?.[productId] ?? {}),
                        unit_price: unitPrice === '' ? null : Number(unitPrice),
                        responded_at: unitPrice !== '' ? new Date().toISOString() : null,
                    },
                },
            },
        });
    };

    const saveQuotes = () => {
        post(route('operation.purchase-quotes.supplier-quotes', quote.id), {
            preserveScroll: true,
        });
    };

    const convertToPurchase = () => {
        if (!selectedSupplierId || isLocked) {
            return;
        }

        router.post(route('commercial.documents.convert', quote.id), {
            target_type: 'purchase_order',
            supplier_id: selectedSupplierId,
        }, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const handleCancel = async () => {
        const accepted = await confirm({
            title: 'Cancelar cotação?',
            message: 'A cotação será marcada como cancelada e permanecerá no histórico.',
            confirmLabel: 'Sim, cancelar',
            cancelLabel: 'Voltar',
        });

        if (!accepted) {
            return;
        }

        router.post(route('commercial.documents.cancel', quote.id), {}, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const handleDelete = async () => {
        const accepted = await confirm({
            title: 'Excluir cotação?',
            message: 'Esta ação não pode ser desfeita.',
            confirmLabel: 'Excluir',
        });

        if (!accepted) {
            return;
        }

        router.delete(route('operation.purchase-quotes.destroy', quote.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <div className="space-y-6">
            <section className="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-900">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="text-lg font-semibold text-gray-900 dark:text-gray-100">{quote.number}</h2>
                            <StatusBadge entityType="purchase_quote" value={quote.status} labels={commercialDocumentStatusLabels} tones={commercialDocumentStatusTones} />
                        </div>
                        <p className="mt-1 text-sm text-gray-500">
                            Fornecedores: {suppliers.map((party) => party.partner?.name).filter(Boolean).join(', ') || '—'}
                        </p>
                    </div>
                    {onClose && (
                        <SecondaryButton type="button" onClick={onClose}>
                            Fechar
                        </SecondaryButton>
                    )}
                </div>
            </section>

            <section className="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
                <table className="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                    <thead className="bg-gray-50 dark:bg-gray-800/60">
                        <tr>
                            <th className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">Produto</th>
                            <th className="px-3 py-2 text-right font-medium text-gray-600 dark:text-gray-300">Qtd.</th>
                            {suppliers.map((party) => (
                                <th key={party.partner_id} className="px-3 py-2 text-left font-medium text-gray-600 dark:text-gray-300">
                                    {party.partner?.name ?? party.partner_id}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-800">
                        {matrix.map(({ item, quotes }) => (
                            <tr key={item.id}>
                                <td className="px-3 py-2 text-gray-800 dark:text-gray-100">{item.product?.name ?? item.description}</td>
                                <td className="px-3 py-2 text-right tabular-nums text-gray-600">{item.quantity}</td>
                                {quotes.map((entry) => (
                                    <td key={entry.partnerId} className="px-3 py-2">
                                        <CurrencyInput
                                            className="block w-full min-w-[7rem]"
                                            value={entry.unitPrice}
                                            onChange={(e) => updateQuotePrice(entry.partnerId, item.product_id, e.target.value)}
                                            aria-label={`Preço ${entry.partnerName}`}
                                            disabled={isLocked}
                                        />
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <section className="flex flex-wrap items-center gap-3">
                {!isLocked && (
                    <>
                        <SecondaryButton type="button" onClick={saveQuotes} disabled={processing}>
                            Salvar comparativo
                        </SecondaryButton>
                        <select
                            className="rounded-md border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-800"
                            value={selectedSupplierId}
                            onChange={(e) => setSelectedSupplierId(e.target.value)}
                        >
                            <option value="">Escolher fornecedor vencedor</option>
                            {suppliers.map((party) => (
                                <option key={party.partner_id} value={party.partner_id}>
                                    {party.partner?.name ?? party.partner_id}
                                </option>
                            ))}
                        </select>
                        <PrimaryButton type="button" onClick={convertToPurchase} disabled={!selectedSupplierId}>
                            Transformar em compra
                        </PrimaryButton>
                    </>
                )}
                {!isLocked && (
                    <>
                        <SecondaryButton type="button" onClick={handleCancel}>
                            Cancelar cotação
                        </SecondaryButton>
                        <DangerButton type="button" onClick={handleDelete}>
                            Excluir
                        </DangerButton>
                    </>
                )}
            </section>
        </div>
    );
}
