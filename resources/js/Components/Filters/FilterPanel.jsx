import { useState } from 'react';
import FilterRows from '@/Components/Filters/FilterRows';
import Icon from '@/Components/Icon';
import { ICONS } from '@/config/icons';

export default function FilterPanel({ schema, fieldLabels, value, onChange, onApply }) {
    const [open, setOpen] = useState(false);
    const [panelSession, setPanelSession] = useState(0);
    const filterCount = value ? value.split(' AND ').filter(Boolean).length : 0;

    const toggleOpen = () => {
        setOpen((wasOpen) => {
            if (! wasOpen) {
                setPanelSession((session) => session + 1);
            }

            return ! wasOpen;
        });
    };

    return (
        <div className="relative">
            <button
                type="button"
                onClick={toggleOpen}
                className="inline-flex items-center gap-2 rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200"
            >
                <Icon name={ICONS.filter} />
                Filtrar
                {filterCount > 0 && (
                    <span className="rounded-full bg-indigo-600 px-1.5 py-0.5 text-xs text-white">
                        {filterCount}
                    </span>
                )}
            </button>

            {open && (
                <div className="absolute left-0 z-30 mt-2 w-max min-w-72 max-w-[calc(100vw-2rem)] rounded-lg border border-gray-200 bg-white p-4 shadow-xl dark:border-gray-600 dark:bg-gray-800">
                    <FilterRows
                        key={panelSession}
                        schema={schema}
                        fieldLabels={fieldLabels}
                        value={value}
                        onChange={onChange}
                    />
                    <div className="mt-4 flex justify-end gap-2 border-t border-gray-100 pt-3 dark:border-gray-700">
                        <button
                            type="button"
                            className="inline-flex items-center gap-2 rounded-md px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700"
                            onClick={() => setOpen(false)}
                        >
                            <Icon name={ICONS.cancel} />
                            Cancelar
                        </button>
                        <button
                            type="button"
                            className="inline-flex items-center gap-2 rounded-md bg-indigo-600 px-3 py-1.5 text-sm text-white hover:bg-indigo-700"
                            onClick={() => {
                                onApply?.();
                                setOpen(false);
                            }}
                        >
                            <Icon name={ICONS.apply} />
                            Aplicar
                        </button>
                    </div>
                </div>
            )}
        </div>
    );
}
