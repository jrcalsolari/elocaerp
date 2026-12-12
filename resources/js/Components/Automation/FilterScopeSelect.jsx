import InputLabel from '@/Components/InputLabel';
import { scopeOptionsFromSchema } from '@/utils/automationFilterScopes';
import { usePage } from '@inertiajs/react';

export default function FilterScopeSelect({
    flowConditionSchema,
    filterScopeOptions = [],
    value,
    onChange,
    label = 'Tabela / registro',
    className = '',
}) {
    const sharedOptions = usePage().props.filterScopeOptions ?? [];
    const options =
        filterScopeOptions.length > 0
            ? filterScopeOptions
            : sharedOptions.length > 0
              ? sharedOptions
              : scopeOptionsFromSchema(flowConditionSchema);

    const groups = options.reduce((acc, opt) => {
        if (!acc[opt.group]) {
            acc[opt.group] = [];
        }
        acc[opt.group].push(opt);

        return acc;
    }, {});

    const groupNames = Object.keys(groups).sort((a, b) => a.localeCompare(b, 'pt-BR'));

    return (
        <div className={className}>
            <InputLabel value={label} />
            <select
                className="mt-1 w-full rounded-lg border border-gray-200 bg-white px-2 py-2 text-sm dark:border-gray-600 dark:bg-gray-900"
                value={value}
                onChange={(e) => onChange(e.target.value)}
            >
                {groupNames.map((group) => (
                    <optgroup key={group} label={group}>
                        {groups[group].map((opt) => (
                            <option key={opt.id} value={opt.id}>
                                {opt.label}
                            </option>
                        ))}
                    </optgroup>
                ))}
            </select>
            <p className="mt-1 text-[11px] text-gray-500 dark:text-gray-400">
                Escolha em qual tabela do ERP o filtro será avaliado. Em gatilhos de documento, registros relacionados
                (ex.: parceiro, NF) são resolvidos automaticamente quando existirem.
            </p>
        </div>
    );
}