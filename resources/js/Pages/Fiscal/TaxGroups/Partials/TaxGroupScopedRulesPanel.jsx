import FormCollectionPanel from '@/Components/Form/FormCollectionPanel';
import SecondaryButton from '@/Components/SecondaryButton';
import TaxGroupScopeFields from '@/Pages/Fiscal/TaxGroups/Partials/TaxGroupScopeFields';

export default function TaxGroupScopedRulesPanel({
    title = 'Configurações por filial',
    items,
    onChange,
    branches,
    operationNatures,
    emptyMessage,
    renderFields,
    errorsPrefix = '',
    getFieldError = () => null,
}) {
    const updateItem = (index, patch) => {
        const next = [...items];
        next[index] = { ...next[index], ...patch };
        onChange(next);
    };

    const addItem = () => {
        onChange([
            ...items,
            { branch_id: '', operation_nature_ids: [] },
        ]);
    };

    return (
        <FormCollectionPanel
            items={items}
            emptyIcon="sliders"
            emptyTitle={title}
            emptyMessage={emptyMessage}
            addLabel="Adicionar configuração"
            onAdd={addItem}
        >
            {items.map((item, index) => (
                <div key={item.id ?? `scoped-${index}`} className="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <div className="flex items-center justify-between gap-2">
                        <p className="text-sm font-medium text-gray-700 dark:text-gray-200">
                            Configuração {index + 1}
                        </p>
                        <SecondaryButton
                            type="button"
                            onClick={() => onChange(items.filter((_, i) => i !== index))}
                        >
                            Remover
                        </SecondaryButton>
                    </div>
                    <TaxGroupScopeFields
                        mode="scoped"
                        branchRequired
                        branches={branches}
                        operationNatures={operationNatures}
                        branchId={item.branch_id ?? ''}
                        operationNatureIds={item.operation_nature_ids ?? []}
                        onBranchChange={(branchId) => updateItem(index, { branch_id: branchId })}
                        onNaturesChange={(ids) => updateItem(index, { operation_nature_ids: ids })}
                        branchError={getFieldError(`${errorsPrefix}.${index}.branch_id`)}
                        naturesError={getFieldError(`${errorsPrefix}.${index}.operation_nature_ids`)}
                    />
                    {renderFields(item, index, (field, value) => updateItem(index, { [field]: value }))}
                </div>
            ))}
        </FormCollectionPanel>
    );
}