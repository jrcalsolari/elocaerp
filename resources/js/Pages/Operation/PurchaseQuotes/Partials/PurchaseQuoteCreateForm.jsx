import EntityRelationField from '@/Components/Form/EntityRelationField';
import { addCalendarDays, formatDate, toCalendarDateInput } from '@/utils/datetime';
import FormActions from '@/Components/Form/FormActions';
import FormContextBar from '@/Components/Form/FormContextBar';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import FormSection from '@/Components/FormSection';
import { textareaClasses } from '@/config/formClasses';
import { hasChoice, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useId } from 'react';

const emptyItem = (catalog) => ({
    product_id: catalog[0]?.id ?? '',
    description: catalog[0]?.name ?? '',
    quantity: 1,
    is_service: false,
});

export function PurchaseQuoteCreateForm({
    suppliers,
    products,
    serviceProducts = [],
    branches,
    sequencePreview = '',
    onCancel,
    cancelHref,
}) {
    const formId = useId();
    const showEssentialCreate = useEssentialCreateMode(null);
    const mainBranch = branches.find((branch) => branch.is_main) ?? branches[0];
    const productCatalog = products.filter((product) => !product.is_service);

    const { data, setData, post, processing, errors } = useForm({
        branch_id: mainBranch?.id ?? branches[0]?.id ?? '',
        issue_date: toCalendarDateInput(),
        valid_until: addCalendarDays(new Date(), 15),
        supplier_ids: suppliers[0] ? [suppliers[0].id] : [],
        notes: '',
        internal_notes: '',
        items: productCatalog[0] ? [emptyItem(productCatalog)] : [],
    });

    useEffect(() => {
        if (!showEssentialCreate || data.branch_id || !mainBranch?.id) {
            return;
        }

        setData('branch_id', mainBranch.id);
    }, [showEssentialCreate, mainBranch?.id, data.branch_id, setData]);

    const primarySupplierId = data.supplier_ids[0] ?? '';

    const setPrimarySupplier = (supplierId) => {
        if (!supplierId) {
            setData('supplier_ids', []);
            return;
        }

        setData('supplier_ids', [supplierId]);
    };

    const addSupplier = () => {
        const next = suppliers.find((supplier) => !data.supplier_ids.includes(supplier.id));
        if (next) {
            setData('supplier_ids', [...data.supplier_ids, next.id]);
        }
    };

    const removeSupplier = (supplierId) => {
        setData('supplier_ids', data.supplier_ids.filter((id) => id !== supplierId));
    };

    const addProductItem = () => setData('items', [...data.items, emptyItem(productCatalog)]);
    const removeProductItem = (index) => setData('items', data.items.filter((_, i) => i !== index));

    const submit = (e) => {
        e.preventDefault();
        post(route('operation.purchase-quotes.store'), { preserveScroll: true });
    };

    const productItemsSection = (
        <FormSection title="Produtos" icon="box" description="Itens solicitados. Os preços são preenchidos depois, no comparativo." collapsible={false}>
            <div className="space-y-3">
                {data.items.map((item, index) => (
                    <FormGrid key={`item-${index}`}>
                        <FormField label="Produto" span={8} error={getFieldError(errors, `items.${index}.product_id`)}>
                            <EntityRelationField
                                relationKey="product"
                                value={item.product_id ?? ''}
                                onChange={(val) => {
                                    const selected = productCatalog.find((entry) => String(entry.id) === String(val));
                                    const next = [...data.items];
                                    next[index] = {
                                        ...next[index],
                                        product_id: val,
                                        description: selected?.name ?? '',
                                    };
                                    setData('items', next);
                                }}
                                options={productCatalog}
                            />
                        </FormField>
                        <FormField label="Qtd." span={3} error={getFieldError(errors, `items.${index}.quantity`)}>
                            <TextInput type="number" min="0.0001" step="any" className="block w-full" value={item.quantity} onChange={(e) => {
                                const next = [...data.items];
                                next[index] = { ...next[index], quantity: e.target.value };
                                setData('items', next);
                            }} />
                        </FormField>
                        <div className="flex items-end pb-1">
                            <SecondaryButton type="button" onClick={() => removeProductItem(index)} disabled={data.items.length <= 1}>
                                Remover
                            </SecondaryButton>
                        </div>
                    </FormGrid>
                ))}
                <SecondaryButton type="button" onClick={addProductItem}>
                    Adicionar produto
                </SecondaryButton>
            </div>
        </FormSection>
    );

    const extraSuppliers = data.supplier_ids.slice(1);

    return (
        <form id={formId} onSubmit={submit} className="space-y-5">
            <FormContextBar
                items={[
                    {
                        key: 'branch_id',
                        id: 'branch_id',
                        label: 'Filial',
                        icon: 'building',
                        relationKey: 'branch',
                        value: data.branch_id ?? '',
                        options: branches,
                        onChange: (val) => setData('branch_id', val || ''),
                        error: getFieldError(errors, 'branch_id'),
                        hidden: !hasChoice(branches),
                    },
                ]}
            />

            {sequencePreview ? (
                <p className="text-xs text-gray-500">
                    Próximo código: <strong className="text-gray-700 dark:text-gray-200">{sequencePreview}</strong>
                </p>
            ) : null}

            <FormSection title="Cotação" icon="file-signature" dataTourSection="dados" description="Para quem você vai pedir preço. Pode convidar mais de um fornecedor." collapsible={false}>
                <div className="space-y-3">
                    <FormGrid>
                        <FormField label="Fornecedor" htmlFor="supplier_id" required span={12} error={getFieldError(errors, 'supplier_ids')}>
                            <EntityRelationField
                                relationKey="supplierPartner"
                                id="supplier_id"
                                value={primarySupplierId}
                                onChange={(val) => setPrimarySupplier(val || '')}
                                options={suppliers}
                                hasError={Boolean(getFieldError(errors, 'supplier_ids'))}
                            />
                        </FormField>
                    </FormGrid>
                    {extraSuppliers.map((supplierId) => {
                        const supplier = suppliers.find((entry) => String(entry.id) === String(supplierId));

                        return (
                            <div key={supplierId} className="flex items-center justify-between rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                                <div>
                                    <p className="text-sm font-medium text-gray-800 dark:text-gray-100">{supplier?.name ?? supplierId}</p>
                                    {supplier?.email ? <p className="text-xs text-gray-500">{supplier.email}</p> : null}
                                </div>
                                <SecondaryButton type="button" onClick={() => removeSupplier(supplierId)}>
                                    Remover
                                </SecondaryButton>
                            </div>
                        );
                    })}
                    {primarySupplierId && data.supplier_ids.length < suppliers.length && (
                        <SecondaryButton type="button" onClick={addSupplier}>
                            Convidar outro fornecedor
                        </SecondaryButton>
                    )}
                </div>
            </FormSection>

            {productItemsSection}

            <FormDetailSection
                title="Prazos"
                icon="calendar-days"
                persistKey="purchase-quote:dates"
                errors={errors}
                fields={['issue_date', 'valid_until']}
                summary={[
                    data.issue_date ? { label: 'Data', value: formatDate(data.issue_date) } : null,
                    data.valid_until ? { label: 'Receber até', value: formatDate(data.valid_until) } : null,
                ]}
            >
                <FormGrid>
                    <FormField label="Data" htmlFor="issue_date" span={6} error={getFieldError(errors, 'issue_date')}>
                        <TextInput type="date" id="issue_date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                    </FormField>
                    <FormField label="Prazo de recebimento" htmlFor="valid_until" span={6} error={getFieldError(errors, 'valid_until')}>
                        <TextInput type="date" id="valid_until" className="block w-full" value={data.valid_until} onChange={(e) => setData('valid_until', e.target.value)} />
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormDetailSection
                title="Observações"
                icon="comment"
                persistKey="purchase-quote:notes"
                errors={errors}
                fields={['notes', 'internal_notes']}
                summary={[data.notes ? 'Para o fornecedor' : null, data.internal_notes ? 'Internas' : null]}
            >
                <FormGrid>
                    <FormField label="Visíveis ao fornecedor" htmlFor="notes" span={12} error={getFieldError(errors, 'notes')}>
                        <textarea id="notes" rows={3} value={data.notes} onChange={(e) => setData('notes', e.target.value)} className={textareaClasses} />
                    </FormField>
                    <FormField label="Internas" htmlFor="internal_notes" span={12} error={getFieldError(errors, 'internal_notes')}>
                        <textarea id="internal_notes" rows={3} value={data.internal_notes} onChange={(e) => setData('internal_notes', e.target.value)} className={textareaClasses} />
                    </FormField>
                </FormGrid>
            </FormDetailSection>

            <FormActions formId={formId} processing={processing} submitLabel="Registrar cotação" onCancel={onCancel} cancelHref={cancelHref} />
        </form>
    );
}
