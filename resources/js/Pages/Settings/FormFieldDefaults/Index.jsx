import AppShell from '@/Layouts/AppShell';
import DataTable from '@/Components/DataTable';
import FormAlert from '@/Components/Form/FormAlert';
import ListPageHeader from '@/Components/ListPageHeader';
import ModuleTabsShell from '@/Components/ModuleTabsShell';
import PrimaryButton from '@/Components/PrimaryButton';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import { partnerRoles } from '@/config/partnerRoles';
import { reloadListData } from '@/hooks/useWorkspaceModal';
import { Head, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';

const scopeIcons = Object.fromEntries(
    partnerRoles.map((role) => [role.kind, role.icon]),
);
scopeIcons.generic = 'user-tag';

function buildInitialCellValues(fields) {
    const out = {};
    for (const field of fields) {
        out[field.key] = { ...(field.values ?? {}) };
    }
    return out;
}

function buildEntries(cellValues, fields) {
    const entries = [];
    for (const field of fields) {
        const row = cellValues[field.key] ?? {};
        if (field.audienceMode === 'global') {
            const value = row['*'];
            if (value !== undefined && value !== null && value !== '' && value !== 'inherit') {
                entries.push({ field_key: field.key, audience: '*', value });
            }
            continue;
        }
        for (const audience of field.audiences ?? []) {
            const value = row[audience.value];
            if (value !== undefined && value !== null && value !== '' && value !== 'inherit') {
                entries.push({ field_key: field.key, audience: audience.value, value });
            }
        }
    }
    return entries;
}

function DefaultValueCell({ field, audienceLabel, value, lookupOptions, onChange }) {
    const accessibleName = `${field.label}, ${audienceLabel}`;

    if (field.input === 'boolean') {
        const selectValue = value === true ? 'true' : value === false ? 'false' : 'inherit';
        return (
            <Select
                value={selectValue}
                onChange={(e) => onChange(e.target.value === 'inherit' ? 'inherit' : e.target.value === 'true')}
                aria-label={accessibleName}
            >
                <option value="inherit">Herdar</option>
                <option value="true">Sim</option>
                <option value="false">Não</option>
            </Select>
        );
    }

    if (field.input === 'enum') {
        return (
            <Select
                value={value ?? 'inherit'}
                onChange={(e) => onChange(e.target.value === 'inherit' ? 'inherit' : e.target.value)}
                allowEmpty
                aria-label={accessibleName}
            >
                <option value="inherit">Herdar</option>
                {(field.enumOptions ?? []).map((opt) => (
                    <option key={opt.value} value={opt.value}>{opt.label}</option>
                ))}
            </Select>
        );
    }

    if (field.input === 'lookup') {
        const options = lookupOptions[field.lookup] ?? [];
        return (
            <Select
                value={value ?? 'inherit'}
                onChange={(e) => onChange(e.target.value === 'inherit' ? 'inherit' : e.target.value)}
                allowEmpty
                aria-label={accessibleName}
            >
                <option value="inherit">Herdar</option>
                {options.map((opt) => (
                    <option key={opt.id} value={opt.id}>{opt.label}</option>
                ))}
            </Select>
        );
    }

    if (field.input === 'decimal') {
        return (
            <TextInput
                type="number"
                step="0.01"
                min="0"
                value={value ?? ''}
                onChange={(e) => onChange(e.target.value === '' ? 'inherit' : e.target.value)}
                placeholder="Herdar"
                aria-label={accessibleName}
            />
        );
    }

    return (
        <TextInput
            value={value ?? ''}
            onChange={(e) => onChange(e.target.value === '' ? 'inherit' : e.target.value)}
            placeholder="Herdar"
            aria-label={accessibleName}
        />
    );
}

export default function Index({
    entityType = 'partner',
    scope = 'generic',
    partnerScopes = [],
    fields = [],
    lookupOptions = {},
}) {
    const [cellValues, setCellValues] = useState(() => buildInitialCellValues(fields));

    const form = useForm({
        entity_type: entityType,
        scope,
        entries: [],
    });

    useEffect(() => {
        setCellValues(buildInitialCellValues(fields));
        form.setData({
            entity_type: entityType,
            scope,
            entries: [],
        });
        form.clearErrors();
    }, [entityType, scope, fields]);

    const partnerScopeTabs = useMemo(
        () => partnerScopes.map((option) => ({
            id: option.value,
            label: option.label,
            icon: scopeIcons[option.value] ?? 'user',
        })),
        [partnerScopes],
    );

    const audienceColumns = useMemo(() => {
        const sample = fields.find((f) => f.audienceMode === 'per_type');
        return sample?.audiences ?? [];
    }, [fields]);

    const setCell = (fieldKey, audienceKey, nextValue) => {
        setCellValues((prev) => ({
            ...prev,
            [fieldKey]: {
                ...(prev[fieldKey] ?? {}),
                [audienceKey]: nextValue,
            },
        }));
    };

    const columns = useMemo(() => {
        const base = [
            { key: 'label', label: 'Campo' },
            { key: 'groupLabel', label: 'Aba' },
        ];

        const globalField = fields.find((f) => f.audienceMode === 'global');
        if (globalField) {
            base.push({
                key: 'global',
                label: 'Valor padrão',
                render: (row) => (
                    row.audienceMode === 'global' ? (
                        <DefaultValueCell
                            field={row}
                            audienceLabel="Valor padrão"
                            value={cellValues[row.key]?.['*']}
                            lookupOptions={lookupOptions}
                            onChange={(v) => setCell(row.key, '*', v)}
                        />
                    ) : (
                        <span className="text-xs text-gray-400">—</span>
                    )
                ),
            });
        }

        for (const audience of audienceColumns) {
            base.push({
                key: `aud_${audience.value}`,
                label: audience.label,
                render: (row) => (
                    row.audienceMode === 'per_type' ? (
                        <DefaultValueCell
                            field={row}
                            audienceLabel={audience.label}
                            value={cellValues[row.key]?.[audience.value]}
                            lookupOptions={lookupOptions}
                            onChange={(v) => setCell(row.key, audience.value, v)}
                        />
                    ) : (
                        <span className="text-xs text-gray-400">—</span>
                    )
                ),
            });
        }

        return base;
    }, [fields, cellValues, lookupOptions, audienceColumns]);

    const navigate = (nextScope) => {
        reloadListData({ entity: entityType, scope: nextScope }, undefined, {
            preserveState: false,
            preserveScroll: true,
        });
    };

    const submit = (event) => {
        event.preventDefault();
        const entries = buildEntries(cellValues, fields);
        form.transform(() => ({
            entity_type: entityType,
            scope,
            entries,
        }));
        form.put(route('settings.form-field-defaults.update'), {
            preserveScroll: true,
        });
    };

    const scopeLabel = partnerScopes.find((option) => option.value === scope)?.label ?? scope;

    return (
        <>
            <Head title="Valores padrão" />
            <AppShell
                header={(
                    <ListPageHeader
                        showSearch={false}
                        actions={(
                            <PrimaryButton type="submit" form="form-field-defaults" disabled={form.processing}>
                                Salvar
                            </PrimaryButton>
                        )}
                    />
                )}
            >
                <form id="form-field-defaults" onSubmit={submit} className="space-y-4">
                    <p className="text-sm text-gray-500 dark:text-gray-400">
                        Defina valores iniciais dos formulários de criação. Herdar mantém o padrão atual do sistema.
                        Colunas por tipo de pessoa aplicam-se só ao cadastro novo daquele tipo.
                    </p>

                    {form.errors.entries && (
                        <FormAlert>{form.errors.entries}</FormAlert>
                    )}

                    <ModuleTabsShell
                        tabs={partnerScopeTabs}
                        activeTab={scope}
                        onTabChange={navigate}
                    >
                        <DataTable
                            columns={columns}
                            paginator={{ data: fields }}
                            emptyState={{
                                icon: 'clipboard-list',
                                title: 'Nenhum campo disponível',
                                message: `Não há campos configuráveis para ${scopeLabel}.`,
                            }}
                        />
                    </ModuleTabsShell>
                </form>
            </AppShell>
        </>
    );
}
