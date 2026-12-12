export default function CockpitSkeleton() {
    return (
        <div className="space-y-6 animate-pulse">
            <div className="grid grid-cols-12 gap-3">
                <div className="col-span-12 h-32 rounded-2xl bg-gray-200/80 dark:bg-gray-800 sm:col-span-6 lg:col-span-4" />
                <div className="col-span-12 h-32 rounded-2xl bg-gray-200/80 dark:bg-gray-800 sm:col-span-6 lg:col-span-4" />
                <div className="col-span-6 h-28 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80 sm:col-span-3" />
                <div className="col-span-6 h-28 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80 sm:col-span-3" />
                <div className="col-span-6 h-28 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80 sm:col-span-3" />
                <div className="col-span-6 h-28 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80 sm:col-span-3" />
            </div>
            <div className="grid gap-4 lg:grid-cols-3">
                <div className="h-80 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80 lg:col-span-2" />
                <div className="h-80 rounded-2xl bg-gray-200/70 dark:bg-gray-800/80" />
            </div>
            <p className="text-sm text-gray-500">Carregando indicadores…</p>
        </div>
    );
}
