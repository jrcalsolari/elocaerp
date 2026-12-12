import { useConfirm } from '@/Components/ConfirmDialog';
import EntityRelationField from '@/Components/Form/EntityRelationField';
import FormActions from '@/Components/Form/FormActions';
import FormAlert from '@/Components/Form/FormAlert';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import TextInput from '@/Components/TextInput';
import { textareaClasses } from '@/config/formClasses';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useId, useMemo } from 'react';
import {
    BalanceCards,
    MovementChoice,
    balanceSnapshot,
    findBalance,
    formatQuantity,
    optionName,
} from '@/Pages/Stock/Partials/stockFormUi';

const directions = [
    {
        id: 'in',
        label: 'Entrada',
        hint: 'Soma a quantidade ao saldo do depósito.',
        icon: 'arrow-down',
        iconClass: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
        activeClass: 'border-emerald-400 bg-emerald-50 ring-1 ring-emerald-400 dark:border-emerald-700 dark:bg-emerald-950/40',
    },
    {
        id: 'out',
        label: 'Saída',
        hint: 'Baixa a quantidade do saldo do depósito.',
        icon: 'arrow-up',
        iconClass: 'bg-rose-100 text-rose-700 dark:bg-rose-950 dark:text-rose-300',
        activeClass: 'border-rose-400 bg-rose-50 ring-1 ring-rose-400 dark:border-rose-700 dark:bg-rose-950/40',
    },
];

export default function StockAdjustForm({
    products = [],
    warehouses = [],
    balances = [],
    productId = null,
    warehouseId = null,
    currentQuantity = null,
    onCancel,
    onSuccess,
}) {
    const formId = useId();
    const notesId = useId();
    const confirm = useConfirm();
    const form = useForm({
        product_id: productId ?? null,
        warehouse_id: warehouseId ?? null,
        direction: 'in',
        quantity: '',
        notes: '',
    });

    const snapshot = useMemo(() => {
        const sameContext = currentQuantity != null
            && String(form.data.product_id ?? '') === String(productId ?? '')
            && String(form.data.warehouse_id ?? '') === String(warehouseId ?? '');

        if (sameContext) {
            const row = findBalance(balances, form.data.product_id, form.data.warehouse_id);

            return {
                quantity: Number(currentQuantity),
                reserved: Number(row?.reserved_quantity ?? 0),
                available: row?.available != null
                    ? Number(row.available)
                    : Number(currentQuantity) - Number(row?.reserved_quantity ?? 0),
            };
        }

        return balanceSnapshot(findBalance(balances, form.data.product_id, form.data.warehouse_id));
    }, [balances, currentQuantity, form.data.product_id, form.data.warehouse_id, productId, warehouseId]);

    const quantity = Math.abs(Number(form.data.quantity));
    const hasQuantity = form.data.quantity !== '' && Number.isFinite(quantity);
    const projected = snapshot && hasQuantity
        ? snapshot.quantity + (form.data.direction === 'out' ? -quantity : quantity)
        : null;
    const exceedsBalance = form.data.direction === 'out' && projected != null && projected < Number(snapshot?.reserved ?? 0);
    const selected = Boolean(form.data.product_id && form.data.warehouse_id);

    const submit = async (event) => {
        event.preventDefault();
        form.clearErrors();

        const errors = {};

        if (!form.data.product_id) {
            errors.product_id = 'Selecione um produto.';
        }

        if (!form.data.warehouse_id) {
            errors.warehouse_id = 'Selecione um depósito.';
        }

        if (!hasQuantity || quantity <= 0) {
            errors.quantity = 'Informe uma quantidade positiva.';
        } else if (exceedsBalance) {
            errors.quantity = projected < 0
                ? 'A saída fica maior que o saldo atual.'
                : 'A saída passa do disponível. Há quantidade reservada neste depósito.';
        }

        if (Object.keys(errors).length > 0) {
            form.setError(errors);

            return;
        }

        const directionLabel = form.data.direction === 'out' ? 'saída' : 'entrada';
        const quantityLabel = formatQuantity(quantity) ?? String(form.data.quantity ?? '');
        const productLabel = optionName(products, form.data.product_id) ?? 'produto';
        const warehouseLabel = optionName(warehouses, form.data.warehouse_id) ?? 'depósito';

        const accepted = await confirm({
            title: 'Ajustar estoque?',
            message: `Ajustar estoque: ${directionLabel} de ${quantityLabel} em ${productLabel}, depósito ${warehouseLabel}?`,
            confirmLabel: 'Registrar ajuste',
            variant: form.data.direction === 'out' ? 'danger' : 'primary',
        });

        if (!accepted) {
            return;
        }

        form.transform((data) => ({
            ...data,
            direction: data.direction === 'out' ? 'out' : 'in',
            quantity: Math.abs(Number(data.quantity)),
        }));

        form.post(route('stock.adjust'), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onSuccess?.();
            },
        });
    };

    return (
        <form id={formId} onSubmit={submit} className="mx-auto grid w-full max-w-6xl items-start gap-4 lg:grid-cols-2">
            <FormSection
                title="O que movimentar"
                icon="boxes-stacked"
                description="Escolha o produto e o depósito do saldo."
                collapsible={false}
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
                    <FormField label="Depósito" required span={12} error={getFieldError(form.errors, 'warehouse_id')}>
                        <EntityRelationField
                            relationKey="warehouse"
                            value={form.data.warehouse_id ?? ''}
                            onChange={(value) => form.setData('warehouse_id', value || null)}
                            options={warehouses}
                            hasError={Boolean(getFieldError(form.errors, 'warehouse_id'))}
                            placeholder="Buscar depósito"
                        />
                    </FormField>
                </FormGrid>
            </FormSection>

            <FormSection
                title="Tipo e quantidade"
                icon="arrows-up-down"
                description="A entrada soma. A saída baixa o saldo físico."
                tone={form.data.direction === 'out' ? 'rose' : 'emerald'}
                collapsible={false}
            >
                <div className="space-y-4">
                    <MovementChoice
                        value={form.data.direction}
                        onChange={(direction) => form.setData('direction', direction)}
                        options={directions}
                    />
                    {getFieldError(form.errors, 'direction') ? (
                        <FormAlert tone="danger">{getFieldError(form.errors, 'direction')}</FormAlert>
                    ) : null}
                    <FormGrid>
                        <FormField
                            label="Quantidade"
                            required
                            span={12}
                            error={getFieldError(form.errors, 'quantity')}
                        >
                            <TextInput
                                type="number"
                                step="any"
                                min="0"
                                inputMode="decimal"
                                placeholder="0"
                                className="block w-full text-lg tabular-nums"
                                value={form.data.quantity}
                                onChange={(event) => form.setData('quantity', event.target.value)}
                                hasError={Boolean(getFieldError(form.errors, 'quantity'))}
                            />
                        </FormField>
                    </FormGrid>
                    {snapshot ? (
                        <BalanceCards
                            items={[
                                {
                                    label: 'Saldo atual',
                                    value: snapshot.quantity,
                                    detail: snapshot.reserved > 0
                                        ? `Disponível ${formatQuantity(snapshot.available)} · reservado ${formatQuantity(snapshot.reserved)}`
                                        : 'Quantidade física no depósito',
                                    className: 'border-gray-200 bg-gray-50 text-gray-900 dark:border-gray-700 dark:bg-gray-800/60 dark:text-gray-100',
                                },
                                {
                                    label: 'Depois do ajuste',
                                    value: projected,
                                    detail: hasQuantity ? null : 'Informe a quantidade para simular',
                                    className: exceedsBalance
                                        ? 'border-rose-200 bg-rose-50 text-rose-900 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-100'
                                        : 'border-indigo-200 bg-indigo-50 text-indigo-950 dark:border-indigo-900 dark:bg-indigo-950/40 dark:text-indigo-100',
                                },
                            ]}
                        />
                    ) : (
                        <FormAlert tone="info">
                            {selected
                                ? 'O saldo deste par não está na página atual. Ele será conferido ao registrar.'
                                : 'Selecione produto e depósito para ver o saldo antes de ajustar.'}
                        </FormAlert>
                    )}
                    {exceedsBalance ? (
                        <FormAlert tone="warning">
                            {projected < 0
                                ? 'A saída fica maior que o saldo atual. O ajuste será recusado.'
                                : 'A saída passa do disponível. Há quantidade reservada neste depósito.'}
                        </FormAlert>
                    ) : null}
                </div>
            </FormSection>

            <FormSection
                title="Motivo"
                icon="comment"
                description="Fica gravado na movimentação, para consulta depois."
                collapsible={false}
                tone="slate"
                className="lg:col-span-2"
            >
                <FormField label="Motivo" htmlFor={notesId} span={12} error={getFieldError(form.errors, 'notes')}>
                    <textarea
                        id={notesId}
                        rows={3}
                        maxLength={500}
                        placeholder="Ex.: inventário, avaria, entrada de compra"
                        value={form.data.notes}
                        onChange={(event) => form.setData('notes', event.target.value)}
                        className={textareaClasses}
                    />
                </FormField>
            </FormSection>

            <FormActions formId={formId} processing={form.processing} submitLabel="Registrar ajuste" onCancel={onCancel} />
        </form>
    );
}
