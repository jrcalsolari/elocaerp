import { useConfirm } from '@/Components/ConfirmDialog';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Icon from '@/Components/Icon';
import TextInput from '@/Components/TextInput';
import { textareaClasses } from '@/config/formClasses';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useId, useMemo } from 'react';
import {
    BalanceCards,
    balanceSnapshot,
    findBalance,
    formatQuantity,
    optionName,
} from '@/Pages/Stock/Partials/stockFormUi';

export default function StockTransferForm({
    products = [],
    warehouses = [],
    balances = null,
    onCancel,
    onSuccess,
}) {
    const formId = useId();
    const notesId = useId();
    const confirm = useConfirm();
    const form = useForm({
        product_id: null,
        from_warehouse_id: null,
        to_warehouse_id: null,
        quantity: '',
        notes: '',
    });

    const origin = useMemo(
        () => balanceSnapshot(findBalance(balances, form.data.product_id, form.data.from_warehouse_id)),
        [balances, form.data.product_id, form.data.from_warehouse_id],
    );
    const destination = useMemo(
        () => balanceSnapshot(findBalance(balances, form.data.product_id, form.data.to_warehouse_id)),
        [balances, form.data.product_id, form.data.to_warehouse_id],
    );

    const quantity = Math.abs(Number(form.data.quantity));
    const hasQuantity = form.data.quantity !== '' && Number.isFinite(quantity) && quantity > 0;
    const sameWarehouse = Boolean(
        form.data.from_warehouse_id
        && form.data.to_warehouse_id
        && String(form.data.from_warehouse_id) === String(form.data.to_warehouse_id),
    );
    const exceedsAvailable = origin != null && hasQuantity && quantity > origin.available;
    const canPreview = balances != null;

    const submit = async (event) => {
        event.preventDefault();
        form.clearErrors();

        const errors = {};

        if (!form.data.product_id) {
            errors.product_id = 'Selecione um produto.';
        }

        if (!form.data.from_warehouse_id) {
            errors.from_warehouse_id = 'Selecione o depósito de origem.';
        }

        if (!form.data.to_warehouse_id) {
            errors.to_warehouse_id = 'Selecione o depósito de destino.';
        } else if (sameWarehouse) {
            errors.to_warehouse_id = 'Origem e destino devem ser diferentes.';
        }

        if (!hasQuantity) {
            errors.quantity = 'A quantidade deve ser maior que zero.';
        } else if (exceedsAvailable) {
            errors.quantity = 'A quantidade passa do disponível na origem.';
        }

        if (Object.keys(errors).length > 0) {
            form.setError(errors);

            return;
        }

        const quantityLabel = formatQuantity(quantity) ?? String(form.data.quantity ?? '');
        const productLabel = optionName(products, form.data.product_id) ?? 'produto';
        const fromLabel = optionName(warehouses, form.data.from_warehouse_id) ?? 'origem';
        const toLabel = optionName(warehouses, form.data.to_warehouse_id) ?? 'destino';

        const accepted = await confirm({
            title: 'Transferir estoque?',
            message: `Transferir ${quantityLabel} de ${productLabel}, de ${fromLabel} para ${toLabel}?`,
            confirmLabel: 'Registrar transferência',
        });

        if (!accepted) {
            return;
        }

        form.transform((data) => ({
            ...data,
            quantity: Math.abs(Number(data.quantity)),
        }));

        form.post(route('stock.transfer'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onSuccess?.();
            },
        });
    };

    const transferError = getFieldError(form.errors, 'transfer');

    return (
        <form id={formId} onSubmit={submit} className="mx-auto grid w-full max-w-6xl items-start gap-4 lg:grid-cols-2">
            {transferError ? (
                <div className="lg:col-span-2">
                    <FormAlert tone="danger">{transferError}</FormAlert>
                </div>
            ) : null}
            <FormSection
                title="Produto"
                icon="box"
                description="O mesmo item sai de um depósito e entra no outro."
                collapsible={false}
                className="lg:col-span-2"
            >
                <FormGrid>
                    <FormField label="Produto" required span={12} error={getFieldError(form.errors, 'product_id')}>
                        <EntityRelationField
                            relationKey="product"
                            value={form.data.product_id ?? ''}
                            onChange={(value) => form.setData('product_id', value || null)}
                            options={products}
                            hasError={Boolean(getFieldError(form.errors, 'product_id'))}
                            placeholder="Buscar produto ou SKU"
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormSection
                title="De onde para onde"
                icon="right-left"
                description="Origem e destino precisam ser depósitos diferentes."
                collapsible={false}
                tone="sky"
            >
                <div className="space-y-4">
                    <FormGrid>
                        <FormField label="Depósito origem" required span={12} error={getFieldError(form.errors, 'from_warehouse_id')}>
                            <EntityRelationField
                                relationKey="warehouse"
                                value={form.data.from_warehouse_id ?? ''}
                                onChange={(value) => form.setData('from_warehouse_id', value || null)}
                                options={warehouses}
                                hasError={Boolean(getFieldError(form.errors, 'from_warehouse_id'))}
                                placeholder="Buscar depósito de origem"
                            />
                        </FormField>
                    </FormGrid>
                    <div className="flex justify-center text-gray-300 dark:text-gray-600" aria-hidden>
                        <Icon name="arrow-down" />
                    </div>
                    <FormGrid>
                        <FormField label="Depósito destino" required span={12} error={getFieldError(form.errors, 'to_warehouse_id')}>
                            <EntityRelationField
                                relationKey="warehouse"
                                value={form.data.to_warehouse_id ?? ''}
                                onChange={(value) => form.setData('to_warehouse_id', value || null)}
                                options={warehouses}
                                hasError={Boolean(getFieldError(form.errors, 'to_warehouse_id'))}
                                placeholder="Buscar depósito de destino"
                            />
                        </FormField>
                    </FormGrid>
                    {sameWarehouse ? (
                        <FormAlert tone="warning">Origem e destino devem ser diferentes.</FormAlert>
                    ) : null}
                    {canPreview && origin ? (
                        <BalanceCards
                            items={[
                                {
                                    label: 'Disponível na origem',
                                    value: origin.available,
                                    detail: origin.reserved > 0
                                        ? `Saldo ${formatQuantity(origin.quantity)} · reservado ${formatQuantity(origin.reserved)}`
                                        : 'Pode sair agora',
                                    className: 'border-gray-200 bg-gray-50 text-gray-900 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-100',
                                },
                                {
                                    label: 'Destino depois',
                                    value: destination && hasQuantity ? destination.quantity + quantity : destination?.quantity,
                                    detail: destination ? 'Saldo físico no depósito de destino' : 'Sem saldo neste destino ainda',
                                    className: 'border-sky-200 bg-sky-50 text-sky-950 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-100',
                                },
                            ]}
                        />
                    ) : null}
                    {exceedsAvailable ? (
                        <FormAlert tone="warning">A quantidade passa do disponível na origem. A transferência será recusada.</FormAlert>
                    ) : null}
                </div>
            </FormSection>

            <FormSection
                title="Quantidade"
                icon="hashtag"
                description="Informe quanto sai da origem."
                collapsible={false}
            >
                <FormGrid>
                    <FormField label="Quantidade" required span={12} error={getFieldError(form.errors, 'quantity')}>
                        <TextInput
                            type="number"
                            step="any"
                            min="0.0001"
                            inputMode="decimal"
                            placeholder="0"
                            className="block w-full text-lg tabular-nums"
                            value={form.data.quantity}
                            onChange={(event) => form.setData('quantity', event.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'quantity'))}
                        />
                    </FormField>
                    <FormField label="Observações" htmlFor={notesId} span={12} error={getFieldError(form.errors, 'notes')}>
                        <textarea
                            id={notesId}
                            rows={3}
                            maxLength={500}
                            placeholder="Ex.: reposição da filial"
                            value={form.data.notes}
                            onChange={(event) => form.setData('notes', event.target.value)}
                            className={textareaClasses}
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormActions formId={formId} processing={form.processing} submitLabel="Registrar transferência" onCancel={onCancel} />
        </form>
    );
}
