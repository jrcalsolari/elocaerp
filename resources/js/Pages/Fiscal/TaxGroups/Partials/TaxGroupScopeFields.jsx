import InputLabel from '@/Components/InputLabel';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import Select from '@/Components/Form/Select';
import { codedOptionLabel } from '@/config/formClasses';
import { natureLabel } from '@/Pages/Fiscal/TaxGroups/Partials/taxGroupScopeLabels';
import { useEffect, useState } from 'react';

export { natureLabel };

export default function TaxGroupScopeFields({
    mode = 'scoped',
    branches = [],
    operationNatures = [],
    branchId = '',
    operationNatureIds = [],
    onBranchChange,
    onNaturesChange,
    branchError = null,
    naturesError = null,
    branchRequired = false,
}) {
    const selectedNatureIds = operationNatureIds ?? [];
    const [natureScope, setNatureScope] = useState(() => (selectedNatureIds.length > 0 ? 'specific' : 'all'));

    useEffect(() => {
        if (selectedNatureIds.length > 0) {
            setNatureScope('specific');
        }
    }, [selectedNatureIds.join('|')]);

    const selectAllOperations = () => {
        setNatureScope('all');
        onNaturesChange([]);
    };

    const selectSpecificNatures = () => {
        setNatureScope('specific');
        if (selectedNatureIds.length === 0 && operationNatures.length > 0) {
            onNaturesChange([operationNatures[0].id]);
        }
    };

    const toggleNature = (id) => {
        const set = new Set(selectedNatureIds);
        if (set.has(id)) {
            set.delete(id);
        } else {
            set.add(id);
        }
        const next = [...set];
        setNatureScope(next.length === 0 ? 'all' : 'specific');
        onNaturesChange(next);
    };

    return (
        <div
            className={`mb-4 grid gap-4 rounded-md border border-dashed border-gray-300 bg-gray-50 p-3 dark:border-gray-600 dark:bg-gray-800/50 ${
                mode === 'scoped' ? 'sm:grid-cols-2' : ''
            }`}
        >
            {mode === 'scoped' && (
                <div>
                    <InputLabel value="Filial" required={branchRequired} />
                    <Select
                        value={branchId ?? ''}
                        onChange={(e) => onBranchChange(e.target.value || null)}
                        className="mt-1"
                        allowEmpty={!branchRequired}
                        emptyLabel={branchRequired ? 'Selecione a filial' : 'Todas as filiais'}
                        hasError={Boolean(branchError)}
                    >
                        {branches.map((branch) => (
                            <option key={branch.id} value={branch.id}>
                                {codedOptionLabel(branch.id, branch.name)}
                                {!branch.active ? ' (inativa)' : ''}
                            </option>
                        ))}
                    </Select>
                    {branchError && <p className="mt-1 text-sm text-red-600">{branchError}</p>}
                </div>
            )}
            {mode === 'general' && (
                <p className="text-sm text-gray-600 dark:text-gray-300 sm:col-span-2">
                    Todas as filiais — restringir por natureza de operação abaixo, se necessário.
                </p>
            )}
            <div className={mode === 'general' ? 'sm:col-span-2' : ''}>
                <ToggleSwitch
                    label="Naturezas específicas"
                    description={
                        natureScope === 'specific'
                            ? 'Marque uma ou mais naturezas abaixo'
                            : 'Desligado: vale para todas as operações'
                    }
                    checked={natureScope === 'specific'}
                    onChange={(checked) => (checked ? selectSpecificNatures() : selectAllOperations())}
                />
                {natureScope === 'specific' && (
                    <div className="mt-2 max-h-40 space-y-1 overflow-y-auto rounded border border-gray-200 bg-white p-2 dark:border-gray-600 dark:bg-gray-900">
                        {operationNatures.length === 0 && (
                            <p className="text-sm text-gray-500">Nenhuma natureza ativa cadastrada.</p>
                        )}
                        {operationNatures.map((nature) => (
                            <label key={nature.id} className="flex cursor-pointer items-start gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    className="mt-0.5 rounded border-gray-300"
                                    checked={selectedNatureIds.includes(nature.id)}
                                    onChange={() => toggleNature(nature.id)}
                                />
                                <span>{natureLabel(nature)}</span>
                            </label>
                        ))}
                    </div>
                )}
                {naturesError && <p className="mt-1 text-sm text-red-600">{naturesError}</p>}
            </div>
        </div>
    );
}