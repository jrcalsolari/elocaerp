import FormActions from '@/Components/Form/FormActions';
import ToggleSwitch from '@/Components/Form/ToggleSwitch';
import FormField from '@/Components/Form/FormField';
import TextInput from '@/Components/TextInput';
import Select from '@/Components/Form/Select';
import { PAPER_PRESETS } from '@/Pages/Settings/PrintLayouts/Studio/printLayoutDesignUtils';
import { getFieldError } from '@/utils/formErrors';
import { useForm } from '@inertiajs/react';
import { useEffect } from 'react';

function buildInitialData(record, documentTypes) {
    const presetKey = record?.paper_preset ?? 'a4';
    const preset = PAPER_PRESETS[presetKey] ?? PAPER_PRESETS.a4;

    return {
        name: record?.name ?? '',
        document_type: record?.document_type ?? documentTypes[0]?.value ?? 'invoice',
        active: record?.active ?? true,
        is_default: record?.is_default ?? false,
        paper_preset: presetKey,
        page_width_mm: record?.page_width_mm ?? preset.widthMm,
        page_height_mm: record?.page_height_mm ?? preset.heightMm,
        orientation: record?.orientation ?? 'portrait',
    };
}

export default function PrintLayoutForm({ record = null, paperPresets = [], documentTypes = [], onCancel, onSuccess }) {
    const isEdit = Boolean(record?.id);
    const form = useForm(buildInitialData(record, documentTypes));

    useEffect(() => {
        form.setData(buildInitialData(record, documentTypes));
        form.clearErrors();
    }, [record?.id]);

    const handlePresetChange = (presetKey) => {
        const preset = PAPER_PRESETS[presetKey] ?? PAPER_PRESETS.a4;
        form.setData((current) => ({
            ...current,
            paper_preset: presetKey,
            page_width_mm: preset.widthMm,
            page_height_mm: preset.heightMm,
        }));
    };

    const submit = (e) => {
        e.preventDefault();

        if (isEdit) {
            form.put(route('settings.print-layouts.update', record.id), {
                preserveScroll: true,
                onSuccess: () => onSuccess?.(),
            });
            return;
        }

        form.post(route('settings.print-layouts.store'), {
            preserveScroll: true,
        });
    };

    const isCustom = form.data.paper_preset === 'custom';

    return (
        <form id="print-layout-form" onSubmit={submit} className="space-y-4">
            <FormField label="Nome" required error={getFieldError(form.errors, 'name')}>
                <TextInput
                    className="block w-full"
                    value={form.data.name}
                    onChange={(e) => form.setData('name', e.target.value)}
                    hasError={Boolean(getFieldError(form.errors, 'name'))}
                />
            </FormField>

            {!isEdit && (
                <FormField label="Tipo de documento" required error={getFieldError(form.errors, 'document_type')}>
                    <Select
                        value={form.data.document_type}
                        onChange={(e) => form.setData('document_type', e.target.value)}
                    >
                        {documentTypes.map((type) => (
                            <option key={type.value} value={type.value}>{type.label}</option>
                        ))}
                    </Select>
                </FormField>
            )}

            <FormField label="Papel" required error={getFieldError(form.errors, 'paper_preset')}>
                <Select value={form.data.paper_preset} onChange={(e) => handlePresetChange(e.target.value)}>
                    {paperPresets.map((preset) => (
                        <option key={preset.key} value={preset.key}>{preset.label}</option>
                    ))}
                </Select>
            </FormField>

            {isCustom && (
                <div className="grid grid-cols-2 gap-3">
                    <FormField label="Largura (mm)" error={getFieldError(form.errors, 'page_width_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.page_width_mm} onChange={(e) => form.setData('page_width_mm', e.target.value)} />
                    </FormField>
                    <FormField label="Altura (mm)" error={getFieldError(form.errors, 'page_height_mm')}>
                        <TextInput type="number" step="0.1" value={form.data.page_height_mm} onChange={(e) => form.setData('page_height_mm', e.target.value)} />
                    </FormField>
                </div>
            )}

            <FormField label="Orientação" error={getFieldError(form.errors, 'orientation')}>
                <Select value={form.data.orientation} onChange={(e) => form.setData('orientation', e.target.value)}>
                    <option value="portrait">Retrato</option>
                    <option value="landscape">Paisagem</option>
                </Select>
            </FormField>

            <ToggleSwitch
                checked={form.data.active}
                onChange={(value) => form.setData('active', value)}
                label="Ativo"
            />

            <ToggleSwitch
                checked={form.data.is_default}
                onChange={(value) => form.setData('is_default', value)}
                label="Layout padrão deste tipo"
            />

            <FormActions onCancel={onCancel} processing={form.processing} submitLabel={isEdit ? 'Salvar' : 'Criar e abrir designer'} />
        </form>
    );
}
