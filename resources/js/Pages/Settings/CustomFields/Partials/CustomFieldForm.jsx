import FormActions from '@/Components/Form/FormActions';
import FormDetailSection from '@/Components/Form/FormDetailSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect, useMemo } from 'react';

function defaultScopeForEntity(entityType, partnerScopes, financialTitleScopes) {
    if (entityType === 'partner') {
        return partnerScopes[0]?.value ?? 'generic';
    }

    if (entityType === 'financial_title') {
        return financialTitleScopes[0]?.value ?? 'receivable';
    }

    return null;
}

function scopeOptionsForEntity(entityType, partnerScopes, financialTitleScopes) {
    if (entityType === 'partner') {
        return partnerScopes;
    }

    if (entityType === 'financial_title') {
        return financialTitleScopes;
    }

    return [];
}

export default function CustomFieldForm({
    entityTypes = [],
    fieldTypes = [],
    partnerScopes = [],
    financialTitleScopes = [],
    defaultSortOrder = 1,
    record = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);

    const form = useForm({
        entity_type: entityTypes[0]?.value ?? 'partner',
        scope: defaultScopeForEntity(entityTypes[0]?.value ?? 'partner', partnerScopes, financialTitleScopes),
        key: '',
        label: '',
        type: 'text',
        group: '',
        sort_order: defaultSortOrder,
        active: true,
    });

    const scopeOptions = useMemo(
        () => scopeOptionsForEntity(form.data.entity_type, partnerScopes, financialTitleScopes),
        [form.data.entity_type, partnerScopes, financialTitleScopes],
    );

    const showScope = scopeOptions.length > 0;

    useEffect(() => {
        const entityType = record?.entity_type ?? entityTypes[0]?.value ?? 'partner';

        form.setData({
            entity_type: entityType,
            scope: record?.scope ?? defaultScopeForEntity(entityType, partnerScopes, financialTitleScopes),
            key: record?.key ?? '',
            label: record?.label ?? '',
            type: record?.type ?? 'text',
            group: record?.group ?? '',
            sort_order: record?.sort_order ?? defaultSortOrder,
            active: record?.active ?? true,
        });
        form.clearErrors();
    }, [record?.id, defaultSortOrder]);

    const handleEntityTypeChange = (entityType) => {
        form.setData({
            ...form.data,
            entity_type: entityType,
            scope: defaultScopeForEntity(entityType, partnerScopes, financialTitleScopes),
        });
    };

    const submit = (e) => {
        e.preventDefault();

        const payload = { ...form.data };

        if (!showScope) {
            delete payload.scope;
        }

        if (isEdit) {
            form.transform(() => payload).put(route('settings.custom-fields.update', record.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
            });
            return;
        }

        form.transform(() => payload).post(route('settings.custom-fields.store'), {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    return (
        <form id="custom-field-form" onSubmit={submit} className="space-y-5">
            <FormGrid>
                <FormField label="Módulo" required span={showScope ? 6 : 12} error={getFieldError(form.errors, 'entity_type')}>
                    <Select
                        value={form.data.entity_type ?? ''}
                        onChange={(e) => handleEntityTypeChange(e.target.value)}
                        className="block w-full"
                        disabled={isEdit}
                        hasError={Boolean(getFieldError(form.errors, 'entity_type'))}
                    >
                        {entityTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                </FormField>
                {showScope && (
                    <FormField label="Escopo" required span={6} error={getFieldError(form.errors, 'scope')} hint={isEdit ? 'O escopo não pode ser alterado depois de criado.' : undefined}>
                        <Select
                            value={form.data.scope ?? ''}
                            onChange={(e) => form.setData('scope', e.target.value)}
                            className="block w-full"
                            disabled={isEdit}
                            hasError={Boolean(getFieldError(form.errors, 'scope'))}
                        >
                            {scopeOptions.map((option) => (
                                <option key={option.value} value={option.value}>
                                    {option.label}
                                </option>
                            ))}
                        </Select>
                    </FormField>
                )}
                <FormField label="Rótulo" required span={6} error={getFieldError(form.errors, 'label')}>
                    <TextInput
                        className="block w-full"
                        value={form.data.label}
                        onChange={(e) => form.setData('label', e.target.value)}
                        hasError={Boolean(getFieldError(form.errors, 'label'))}
                    />
                </FormField>
                <FormField label="Tipo" required span={6} error={getFieldError(form.errors, 'type')}>
                    <Select
                        value={form.data.type}
                        onChange={(e) => form.setData('type', e.target.value)}
                        className="block w-full"
                        hasError={Boolean(getFieldError(form.errors, 'type'))}
                    >
                        {fieldTypes.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                </FormField>
                <FormField label="Chave" required span={6} error={getFieldError(form.errors, 'key')} hint={isEdit ? 'A chave não pode ser alterada depois de criada.' : 'Identificador técnico (letras, números, hífen e underscore).'}>
                    <TextInput
                        className="block w-full"
                        value={form.data.key}
                        onChange={(e) => form.setData('key', e.target.value)}
                        disabled={isEdit}
                        hasError={Boolean(getFieldError(form.errors, 'key'))}
                    />
                </FormField>
            </FormGrid>
            <FormDetailSection
                title="Organização"
                icon="layer-group"
                persistKey="custom-field:organization"
                errors={form.errors}
                fields={['group', 'sort_order']}
                summary={[{ label: 'Grupo', value: form.data.group }, { label: 'Ordem', value: form.data.sort_order ? String(form.data.sort_order) : null }]}
                emptySummary="Grupo e ordem de exibição"
            >
                <FormGrid>
                    <FormField label="Grupo" span={6} error={getFieldError(form.errors, 'group')}>
                        <TextInput
                            className="block w-full"
                            value={form.data.group}
                            onChange={(e) => form.setData('group', e.target.value)}
                            hasError={Boolean(getFieldError(form.errors, 'group'))}
                        />
                    </FormField>
                    <FormField label="Ordem" span={6} error={getFieldError(form.errors, 'sort_order')}>
                        <TextInput
                            type="number"
                            min="0"
                            className="block w-full"
                            value={form.data.sort_order}
                            onChange={(e) => form.setData('sort_order', Number(e.target.value))}
                            hasError={Boolean(getFieldError(form.errors, 'sort_order'))}
                        />
                    </FormField>
                </FormGrid>
            </FormDetailSection>
            <ToggleGroup title="Situação" description="Campos inativos deixam de aparecer nos formulários.">
                <ToggleOption
                    label="Ativo"
                    description="Disponível para preenchimento neste módulo."
                    checked={form.data.active}
                    onChange={(checked) => form.setData('active', checked)}
                />
            </ToggleGroup>
            <FormActions formId="custom-field-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
