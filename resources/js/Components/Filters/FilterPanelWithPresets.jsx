import FilterPanel from '@/Components/Filters/FilterPanel';
import Icon from '@/Components/Icon';
import { ICONS } from '@/config/icons';
import {
    deleteReportFilterPreset,
    loadReportFilterPresets,
    saveReportFilterPreset,
} from '@/utils/reportFilterPresets';
import { usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

export default function FilterPanelWithPresets({
    schema,
    fieldLabels,
    value,
    onChange,
    onApply,
    presetKey = null,
    filterSnapshot = {},
}) {
    const { auth, tenant } = usePage().props;
    const userId = auth?.user?.id;
    const tenantId = tenant?.id;

    const [presets, setPresets] = useState(() => (
        presetKey ? loadReportFilterPresets({ tenantId, userId, reportId: presetKey }) : []
    ));
    const [menuOpen, setMenuOpen] = useState(false);
    const [saveOpen, setSaveOpen] = useState(false);
    const [presetName, setPresetName] = useState('');

    const hasPresets = presets.length > 0 && presetKey;

    const snapshot = useMemo(() => ({
        ...filterSnapshot,
        tql: value ?? '',
    }), [filterSnapshot, value]);

    const applyPreset = (preset) => {
        onChange?.(preset.snapshot?.tql ?? '');
        onApply?.(preset.snapshot);
        setMenuOpen(false);
    };

    const handleSave = () => {
        if (!presetKey || !presetName.trim()) {
            return;
        }

        const next = saveReportFilterPreset({
            tenantId,
            userId,
            reportId: presetKey,
            name: presetName.trim(),
            snapshot,
        });
        setPresets(next);
        setPresetName('');
        setSaveOpen(false);
    };

    const handleDelete = (name) => {
        const next = deleteReportFilterPreset({ tenantId, userId, reportId: presetKey, name });
        setPresets(next);
    };

    return (
        <div className="flex flex-wrap items-center gap-2">
            <FilterPanel
                schema={schema}
                fieldLabels={fieldLabels}
                value={value}
                onChange={onChange}
                onApply={() => onApply?.(snapshot)}
            />

            {presetKey && (
                <>
                    {hasPresets && (
                        <div className="relative">
                            <button
                                type="button"
                                onClick={() => setMenuOpen((open) => !open)}
                                className="inline-flex items-center gap-1.5 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
                            >
                                Meus filtros
                                <i className="fa-solid fa-chevron-down text-[10px]" aria-hidden />
                            </button>
                            {menuOpen && (
                                <div className="absolute left-0 z-40 mt-1 min-w-[12rem] rounded-md border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900">
                                    {presets.map((preset) => (
                                        <div key={preset.name} className="flex items-center gap-1 px-2">
                                            <button
                                                type="button"
                                                className="flex-1 rounded px-2 py-1.5 text-left text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                                                onClick={() => applyPreset(preset)}
                                            >
                                                {preset.name}
                                            </button>
                                            <button
                                                type="button"
                                                className="rounded p-1 text-gray-400 hover:text-red-600"
                                                aria-label={`Excluir filtro ${preset.name}`}
                                                onClick={() => handleDelete(preset.name)}
                                            >
                                                <Icon name={ICONS.delete} className="text-xs" />
                                            </button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    )}

                    {saveOpen ? (
                        <div className="flex items-center gap-1">
                            <input
                                type="text"
                                value={presetName}
                                onChange={(e) => setPresetName(e.target.value)}
                                placeholder="Nome do filtro"
                                className="rounded-md border border-gray-300 px-2 py-1 text-sm dark:border-gray-600 dark:bg-gray-800"
                            />
                            <button
                                type="button"
                                className="rounded-md bg-indigo-600 px-2 py-1 text-sm text-white hover:bg-indigo-700"
                                onClick={handleSave}
                            >
                                Salvar
                            </button>
                            <button
                                type="button"
                                className="text-sm text-gray-500"
                                onClick={() => setSaveOpen(false)}
                            >
                                Cancelar
                            </button>
                        </div>
                    ) : (
                        <button
                            type="button"
                            onClick={() => setSaveOpen(true)}
                            className="text-sm font-medium text-indigo-600 hover:text-indigo-700 dark:text-indigo-400"
                        >
                            Salvar filtro
                        </button>
                    )}
                </>
            )}
        </div>
    );
}
