import { useTheme } from '@/contexts/ThemeContext';

const options = [
    { value: 'light', label: 'Claro', icon: 'sun' },
    { value: 'dark', label: 'Escuro', icon: 'moon' },
];

export default function ThemeToggle({ compact = false, iconOnly = false }) {
    const { theme, setTheme } = useTheme();

    if (compact || iconOnly) {
        const current = options.find((o) => o.value === theme) ?? options[0];
        const nextIndex = (options.findIndex((o) => o.value === theme) + 1) % options.length;

        if (iconOnly) {
            return (
                <button
                    type="button"
                    onClick={() => setTheme(options[nextIndex].value)}
                    className="flex h-8 w-8 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                    title={`Tema: ${current.label}`}
                >
                    <i className={`fa-solid fa-${current.icon}`} />
                </button>
            );
        }

        return (
            <button
                type="button"
                onClick={() => setTheme(options[nextIndex].value)}
                className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                title={`Tema: ${current.label}`}
            >
                <i className={`fa-solid fa-${current.icon} w-4 text-center`} />
                Tema: {current.label}
            </button>
        );
    }

    return (
        <div className="flex rounded-lg border border-gray-200 p-0.5 dark:border-gray-700">
            {options.map((option) => (
                <button
                    key={option.value}
                    type="button"
                    onClick={() => setTheme(option.value)}
                    className={`flex min-w-0 flex-1 items-center justify-center gap-1 rounded-md px-1 py-1 text-[11px] font-medium transition-colors ${
                        theme === option.value
                            ? 'bg-indigo-600 text-white'
                            : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800'
                    }`}
                >
                    <i className={`fa-solid fa-${option.icon}`} />
                    {option.label}
                </button>
            ))}
        </div>
    );
}
