import FormActions from '@/Components/Form/FormActions';
import FormAdvancedSection from '@/Components/Form/FormAdvancedSection';
import FormField from '@/Components/Form/FormField';
import FormGrid from '@/Components/Form/FormGrid';
import FormSection from '@/Components/FormSection';
import Select from '@/Components/Form/Select';
import TextInput from '@/Components/TextInput';
import ToggleGroup, { ToggleOption } from '@/Components/Form/ToggleGroup';
import { getFieldError } from '@/utils/formErrors';
import { useEssentialCreateMode } from '@/hooks/useEssentialCreateMode';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

export const STATUS_COLOR_OPTIONS = [
    { value: 'gray', label: 'Cinza' },
    { value: 'green', label: 'Verde' },
    { value: 'red', label: 'Vermelho' },
    { value: 'amber', label: 'Âmbar' },
    { value: 'blue', label: 'Azul' },
    { value: 'indigo', label: 'Índigo' },
    { value: 'purple', label: 'Roxo' },
];

export const STATUS_COLOR_LABELS = Object.fromEntries(
    STATUS_COLOR_OPTIONS.map((option) => [option.value, option.label]),
);

export const STATUS_COLOR_TONES = {
    gray: 'gray',
    green: 'green',
    red: 'red',
    amber: 'amber',
    blue: 'blue',
    indigo: 'indigo',
    purple: 'indigo',
};

export default function StatusForm({
    entityTypes = [],
    defaultSortOrder = 1,
    record = null,
    onCancel,
    onSuccess,
}) {
    const isEdit = Boolean(record?.id);
    const showEssentialCreate = useEssentialCreateMode(record?.id);

    const form = useForm({
        entity_type: entityTypes[0]?.value ?? 'partner',
        key: '',
        label: '',
        color: 'gray',
        is_default: false,
        is_active: true,
        affects_stock: false,
        affects_financial: false,
        blocks_editing: false,
        show_in_listing: true,
        sort_order: defaultSortOrder,
    });

    useEffect(() => {
        form.setData({
            entity_type: record?.entity_type ?? entityTypes[0]?.value ?? 'partner',
            key: record?.key ?? '',
            label: record?.label ?? '',
            color: record?.color ?? 'gray',
            is_default: record?.is_default ?? false,
            is_active: record?.is_active ?? true,
            affects_stock: record?.affects_stock ?? false,
            affects_financial: record?.affects_financial ?? false,
            blocks_editing: record?.blocks_editing ?? false,
            show_in_listing: record?.show_in_listing ?? true,
            sort_order: record?.sort_order ?? defaultSortOrder,
        });
        form.clearErrors();
    }, [record?.id, defaultSortOrder]);

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('settings.statuses.update', record.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
            });
            return;
        }

        form.post(route('settings.statuses.store'), {
            preserveScroll: true,
            onSuccess: () => onSuccess?.(),
        });
    };

    const isFinancial = form.data.entity_type === 'financial_title';

    const behaviorSection = (
        <>
            <ToggleGroup
                title="Comportamento"
                description={
                    isFinancial
                        ? 'Regras aplicadas quando o título financeiro está nesta situação.'
                        : 'Regras aplicadas quando o registro está nesta situação.'
                }
            >
                <ToggleOption
                    label="Padrão"
                    description="Usada automaticamente em novos registros deste módulo."
                    checked={form.data.is_default}
                    onChange={(checked) => form.setData('is_default', checked)}
                />
                {!isFinancial && (
                    <ToggleOption
                        label="Afeta estoque"
                        description="Movimenta saldo ao entrar nesta situação."
                        checked={form.data.affects_stock}
                        onChange={(checked) => form.setData('affects_stock', checked)}
                    />
                )}
                <ToggleOption
                    label={isFinancial ? 'Confirmar lançamento' : 'Afeta financeiro'}
                    description={
                        isFinancial
                            ? 'Define se, ao selecionar esta situação, o lançamento fica quitado (confirmado) ou pendente.'
                            : 'Gera ou bloqueia títulos financeiros.'
                    }
                    checked={form.data.affects_financial}
                    onChange={(checked) => form.setData('affects_financial', checked)}
                />
                <ToggleOption
                    label="Bloqueia edição"
                    description={
                        isFinancial
                            ? 'Quando ativo, o título não pode ser alterado nesta situação.'
                            : 'Impede alterar o registro enquanto estiver nesta situação.'
                    }
                    checked={form.data.blocks_editing}
                    onChange={(checked) => form.setData('blocks_editing', checked)}
                />
                {isFinancial && (
                    <ToggleOption
                        label="Exibir na listagem"
                        description="Títulos nesta situação aparecem na listagem padrão de contas a receber/pagar."
                        checked={form.data.show_in_listing}
                        onChange={(checked) => form.setData('show_in_listing', checked)}
                    />
                )}
            </ToggleGroup>
            <ToggleGroup title="Situação" description="Situações inativas deixam de aparecer nas operações novas.">
                <ToggleOption
                    label="Ativo"
                    description="Disponível para seleção neste módulo."
                    checked={form.data.is_active}
                    onChange={(checked) => form.setData('is_active', checked)}
                />
            </ToggleGroup>
        </>
    );

    const essentialFields = (
        <FormGrid>
            <FormField label="Módulo" required span={6} error={getFieldError(form.errors, 'entity_type')}>
                <Select
                    value={form.data.entity_type ?? ''}
                    onChange={(e) => form.setData('entity_type', e.target.value)}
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
            <FormField label="Rótulo" required span={6} error={getFieldError(form.errors, 'label')}>
                <TextInput
                    className="block w-full"
                    value={form.data.label}
                    onChange={(e) => form.setData('label', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'label'))}
                />
            </FormField>
            <FormField
                label="Chave"
                required
                span={12}
                error={getFieldError(form.errors, 'key')}
                hint={isEdit ? 'A chave não pode ser alterada depois de criada.' : 'Identificador técnico (letras, números, hífen e underscore).'}
            >
                <TextInput
                    className="block w-full"
                    value={form.data.key}
                    onChange={(e) => form.setData('key', e.target.value)}
                    disabled={isEdit}
                    hasError={Boolean(getFieldError(form.errors, 'key'))}
                />
            </FormField>
        </FormGrid>
    );

    const advancedFields = (
        <>
            <FormGrid>
                <FormField label="Cor" span={6} error={getFieldError(form.errors, 'color')}>
                    <Select
                        value={form.data.color}
                        onChange={(e) => form.setData('color', e.target.value)}
                        className="block w-full"
                        hasError={Boolean(getFieldError(form.errors, 'color'))}
                    >
                        {STATUS_COLOR_OPTIONS.map((option) => (
                            <option key={option.value} value={option.value}>
                                {option.label}
                            </option>
                        ))}
                    </Select>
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
            {behaviorSection}
        </>
    );

    return (
        <form id="status-form" onSubmit={submit} className="space-y-5">
            {showEssentialCreate ? (
                <>
                    <FormSection title="Situação" icon="flag" description="Módulo, rótulo visível e chave técnica." collapsible={false}>
                        {essentialFields}
                    </FormSection>
                    <FormAdvancedSection description="Cor, ordem de exibição e regras de comportamento.">
                        {advancedFields}
                    </FormAdvancedSection>
                </>
            ) : (
                <>
                    {essentialFields}
                    {advancedFields}
                </>
            )}
            <FormActions formId="status-form" processing={form.processing} onCancel={onCancel} />
        </form>
    );
}
