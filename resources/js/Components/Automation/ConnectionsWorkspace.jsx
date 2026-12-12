import ConnectionCard from '@/Components/Automation/ConnectionCard';
import Icon from '@/Components/Icon';

export default function ConnectionsWorkspace({ connections, onCreate }) {
    const enabledCount = connections.filter((c) => c.enabled).length;

    return (
        <div data-tour="automation-connections" className="flex flex-col gap-6">
            <header className="rounded-2xl border border-gray-200 bg-white/90 px-5 py-4 shadow-sm dark:border-gray-700 dark:bg-gray-900/90">
                <h2 className="text-base font-semibold text-gray-900 dark:text-white">Conexões com APIs</h2>
                <p className="mt-1 text-sm text-gray-600 dark:text-gray-400">
                    {connections.length === 0
                        ? 'Nenhuma conexão ainda — cadastre a URL, o token e o mapa de campos da sua API.'
                        : `${connections.length} conexão${connections.length === 1 ? '' : 'ões'} · ${enabledCount} ligada${enabledCount === 1 ? '' : 's'}`}
                </p>
            </header>

            {connections.length === 0 ? (
                <ConnectionsEmpty onCreate={onCreate} />
            ) : (
                <ul className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                    {connections.map((connection) => (
                        <li key={connection.id}>
                            <ConnectionCard connection={connection} />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function ConnectionsEmpty({ onCreate }) {
    return (
        <ConnectionsEmptyPanel>
            <Icon name="plug" className="h-12 w-12 text-indigo-300 dark:text-indigo-700" />
            <h3 className="mt-4 text-lg font-semibold text-gray-900 dark:text-white">Ligue um sistema de fora</h3>
            <p className="mt-2 max-w-md text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                Defina URL, token e o mapa de campos em duas colunas. Cada ação vira ferramenta para seus agentes — sem
                JSON na cara do usuário.
            </p>
            <button
                type="button"
                onClick={onCreate}
                className="mt-6 inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-indigo-500"
            >
                <Icon name="plus" className="h-4 w-4" />
                Criar primeira conexão
            </button>
        </ConnectionsEmptyPanel>
    );
}

function ConnectionsEmptyPanel({ children }) {
    return (
        <div className="flex flex-col items-center rounded-3xl border border-dashed border-indigo-200 bg-gradient-to-b from-indigo-50/80 to-white px-8 py-14 text-center dark:border-indigo-900 dark:from-indigo-950/30 dark:to-gray-900">
            {children}
        </div>
    );
}
