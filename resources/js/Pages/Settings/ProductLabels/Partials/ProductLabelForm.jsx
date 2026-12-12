import FormActions from '@/Components/Form/FormActions';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import { applyPresetToForm, PAPER_PRESETS } from '@/Pages/Settings/ProductLabels/paperPresets';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

function buildInitialData(record, paperPresets) {
    const presetKey = record?.paper_preset ?? 'a4_2x5';
    const preset = PAPER_PRESETS[presetKey] ?? PAPER_PRESETS.a4_2x5;

    return {
        name: record?.name ?? '',
        active: record?.active ?? true,
        is_default: record?.is_default ?? false,
        paper_preset: presetKey,
        page_width_mm: record?.page_width_mm ?? preset.page_width_mm,
        page_height_mm: record?.page_height_mm ?? preset.page_height_mm,
        orientation: record?.orientation ?? preset.orientation,
        label_width_mm: record?.label_width_mm ?? preset.label_width_mm,
        label_height_mm: record?.label_height_mm ?? preset.label_height_mm,
        columns: record?.columns ?? preset.columns,
        rows: record?.rows ?? preset.rows,
        gap_x_mm: record?.gap_x_mm ?? preset.gap_x_mm,
        gap_y_mm: record?.gap_y_mm ?? preset.gap_y_mm,
        margin_top_mm: record?.margin_top_mm ?? preset.margin_top_mm,
        margin_right_mm: record?.margin_right_mm ?? preset.margin_right_mm,
        margin_bottom_mm: record?.margin_bottom_mm ?? preset.margin_bottom_mm,
        margin_left_mm: record?.margin_left_mm ?? preset.margin_left_mm,
    };
}

export default function ProductLabelForm({ record = null, paperPresets = [], onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);
    const form = useForm(buildInitialData(record, paperPresets));

    useEffect(() => {
        form.setData(buildInitialData(record, paperPresets));
        form.clearErrors();
    }, [record?.id]);

    const handlePresetChange = (presetKey) => {
        form.setData((current) => applyPresetToForm(presetKey, { ...current, paper_preset: presetKey }));
    };

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('settings.product-labels.update', record.id), {
                preserveScroll: true,
                onSuccess,
            });
            return;
        }

        form.post(route('settings.product-labels.store'), {
            preserveScroll: true,
        });
    };

    const isCustom = form.data.paper_preset === 'custom';

    return (
        <form id="product-label-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome do modelo" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>

            <FormField label="Papel / preset" required error={getFieldError(form.errors, 'paper_preset')}>
                <select
                    className="block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-gray-700 dark:bg-gray-900"
                    value={form.data.paper_preset}
                    onChange={(e) => handlePresetChange(e.target.value)}
                >
                    {(paperPresets.length ? paperPresets : Object.entries(PAPER_PRESETS).map(([key, p]) => ({ key, label: p.label }))).map((preset) => (
                        <option key={preset.key} value={preset.key}>{preset.label}</option>
                    ))}
                </select>
            </FormField>

            {isCustom && (
                <div className="grid grid-cols-2 gap-3">
                    <FormField label="Largura folha (mm)" error={getFieldError(form.errors, 'page_width_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.page_width_mm} onChange={(e) => form.setData('page_width_mm', e.target.value)} />
                    </FormField>
                    <FormField label="Altura folha (mm)" error={getFieldError(form.errors, 'page_height_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.page_height_mm} onChange={(e) => form.setData('page_height_mm', e.target.value)} />
                    </FormField>
                    <FormField label="Largura etiqueta (mm)" error={getFieldError(form.errors, 'label_width_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.label_width_mm} onChange={(e) => form.setData('label_width_mm', e.target.value)} />
                    </FormField>
                    <FormField label="Altura etiqueta (mm)" error={getFieldError(form.errors, 'label_height_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.label_height_mm} onChange={(e) => form.setData('label_height_mm', e.target.value)} />
                    </FormField>
                    <FormField label="Colunas" error={getFieldError(form.errors, 'columns')}>
                        <TextInput type="number" min="1" value={form.data.columns} onChange={(e) => form.setData('columns', e.target.value)} />
                    </FormField>
                    <FormField label="Linhas" error={getFieldError(form.errors, 'rows')}>
                        <TextInput type="number" min="1" value={form.data.rows} onChange={(e) => form.setData('rows', e.target.value)} />
                    </FormField>
                </div>
            )}

            {!isCustom && (
                <p className="text-sm text-gray-500 dark:text-gray-400">
                    Grade: {form.data.columns} colunas × {form.data.rows} linhas — etiqueta {form.data.label_width_mm}×{form.data.label_height_mm} mm
                </p>
            )}

            <ToggleSwitch label="Modelo padrão" checked={Boolean(form.data.is_default)} onChange={(checked) => form.setData('is_default', checked)} />
            <ToggleSwitch label="Ativo" checked={Boolean(form.data.active)} onChange={(checked) => form.setData('active', checked)} />

            <FormActions processing={form.processing} onCancel={onCancel} submitLabel={isEdit ? 'Salvar' : 'Criar e abrir designer'} />
        </form>
    );
}
