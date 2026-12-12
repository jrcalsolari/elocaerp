import EntityRelationField from '@/Components/Form/EntityRelationField';
import { addCalendarDays, toCalendarDateInput } from '@/utils/datetime';
import FormActions from '@/Components/Form/FormActions';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import FormSection from '@/Components/FormSection';
import { textareaClasses } from '@/config/formClasses';
import { hideWhenSingleOption, useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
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

    const advancedSections = (
        <>
            <FormGrid>
                {!hideWhenSingleOption(branches, showEssentialCreate) && (
                    <FormField label="Filial" htmlFor="branch_id" span={4} error={getFieldError(errors, 'branch_id')}>
                        <EntityRelationField
                            relationKey="branch"
                            value={data.branch_id ?? ''}
                            onChange={(val) => setData('branch_id', val || '')}
                            options={branches}
                        />
                    </FormField>
                )}
                <FormField label="Data" htmlFor="issue_date" span={4} error={getFieldError(errors, 'issue_date')}>
                    <TextInput type="date" className="block w-full" value={data.issue_date} onChange={(e) => setData('issue_date', e.target.value)} />
                </FormField>
                <FormField label="Prazo de recebimento" htmlFor="valid_until" span={4} error={getFieldError(errors, 'valid_until')}>
                    <TextInput type="date" className="block w-full" value={data.valid_until} onChange={(e) => setData('valid_until', e.target.value)} />
                </FormField>
            </FormGrid>

            <FormSection title="Fornecedores adicionais" icon="truck-field" collapsible={false}>
                <div className="space-y-3">
                    {data.supplier_ids.map((supplierId) => {
                        const supplier = suppliers.find((entry) => String(entry.id) === String(supplierId));

                        return (
                            <div key={supplierId} className="flex items-center justify-between rounded-lg border border-gray-200 px-3 py-2 dark:border-gray-700">
                                <div>
                                    <p className="text-sm font-medium text-gray-800 dark:text-gray-100">{supplier?.name ?? supplierId}</p>
                                    {supplier?.email ? <p className="text-xs text-gray-500">{supplier.email}</p> : null}
                                </div>
                                {data.supplier_ids.length > 1 && (
                                    <SecondaryButton type="button" onClick={() => removeSupplier(supplierId)}>
                                        Remover
                                    </SecondaryButton>
                                )}
                            </div>
                        );
                    })}
                    {data.supplier_ids.length < suppliers.length && (
                        <SecondaryButton type="button" onClick={addSupplier}>
                            Adicionar fornecedor
                        </SecondaryButton>
                    )}
                </div>
            </FormSection>

            <FormGrid>
                <FormField label="Visíveis ao fornecedor" span={12} error={getFieldError(errors, 'notes')}>
                    <textarea rows={3} value={data.notes} onChange={(e) => setData('notes', e.target.value)} className={textareaClasses} />
                </FormField>
                <FormField label="Internas" span={12} error={getFieldError(errors, 'internal_notes')}>
                    <textarea rows={3} value={data.internal_notes} onChange={(e) => setData('internal_notes', e.target.value)} className={textareaClasses} />
                </FormField>
            </FormGrid>
        </>
    );

    return (
        <form id={formId} onSubmit={submit} className="space-y-5">
            {sequencePreview ? (
                <p className="text-xs text-gray-500">
                    Próximo código: <strong className="text-gray-700 dark:text-gray-200">{sequencePreview}</strong>
                </p>
            ) : null}

            {showEssentialCreate ? (
                <>
                    <FormSection title="Cotação" icon="file-signature" description="Fornecedor e item solicitado. Filial e datas usam o padrão do tenant." collapsible={false}>
                        <FormGrid>
                            <FormField label="Fornecedor" htmlFor="supplier_id" required span={12} error={getFieldError(errors, 'supplier_ids')}>
                                <EntityRelationField
                                    relationKey="supplierPartner"
                                    value={primarySupplierId}
                                    onChange={(val) => setPrimarySupplier(val || '')}
                                    options={suppliers}
                                    hasError={Boolean(getFieldError(errors, 'supplier_ids'))}
                                />
                            </FormField>
                        </FormGrid>
                    </FormSection>
                    {productItemsSection}
                    <FormAdvancedSection description="Filial, datas, fornecedores extras e observações.">
                        {advancedSections}
                    </FormAdvancedSection>
                </>
            ) : (
                <>
                    <FormSection title="Dados gerais" icon="file-signature" collapsible={false}>
                        {advancedSections}
                    </FormSection>
                    {productItemsSection}
                </>
            )}

            <FormActions formId={formId} processing={processing} submitLabel="Registrar cotação" onCancel={onCancel} cancelHref={cancelHref} />
        </form>
    );
}
