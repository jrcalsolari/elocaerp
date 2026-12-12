import Icon from '@/Components/Icon';

const TABS = [
    { key: 'main', label: 'Resumo', icon: 'list' },
    { key: 'gantt', label: 'Gantt', icon: 'bars-staggered' },
    { key: 'list', label: 'Lista', icon: 'table-list' },
    { key: 'map', label: 'Mapa', icon: 'map' },
];

export default function ControlPanelViewTabs({ view, onChange }) {
    return (
        <div className="flex flex-wrap gap-1 rounded-xl border border-gray-200/80 bg-white/80 p-0.5 dark:border-gray-700 dark:bg-gray-800/80">
            {TABS.map((tab) => {
                const active = view === tab.key;

                return (
                    <button
                        key={tab.key}
                        type="button"
                        onClick={() => onChange(tab.key)}
                        className={[
                            'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-sm font-medium transition',
                            active
                                ? 'bg-indigo-600 text-white shadow-sm'
                                : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700',
                        ].join(' ')}
                    >
                        <Icon name={tab.icon} className="text-xs" />
                        {tab.label}
                    </button>
                );
            })}
        </div>
    );
}
