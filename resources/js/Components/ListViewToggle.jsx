import Icon from '@/Components/Icon';

const modes = [
    { key: 'table', label: 'Tabela', icon: 'table' },
    { key: 'kanban', label: 'Kanban', icon: 'table-columns' },
];

export default function ListViewToggle({ view = 'table', onChange }) {
    return (
        <div
            className="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 dark:border-gray-700 dark:bg-gray-800/80"
            role="group"
            aria-label="Modo de visualização"
            data-tour="tour-view-toggle"
        >
            {modes.map((mode) => {
                const active = view === mode.key;

                return (
                    <button
                        key={mode.key}
                        type="button"
                        onClick={() => onChange?.(mode.key)}
                        aria-pressed={active}
                        title={`${mode.label} (Shift+V)`}
                        className={`inline-flex items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-medium transition ${
                            active
                                ? 'bg-white text-indigo-700 shadow-sm dark:bg-gray-900 dark:text-indigo-300'
                                : 'text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200'
                        }`}
                    >
                        <Icon name={mode.icon} className="text-[11px]" />
                        <span className="hidden sm:inline">{mode.label}</span>
                    </button>
                );
            })}
        </div>
    );
}
