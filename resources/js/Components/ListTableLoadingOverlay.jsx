export default function ListTableLoadingOverlay() {
    return (
        <div
            className="absolute inset-0 z-20 flex items-center justify-center bg-white/50 backdrop-blur-[2px] dark:bg-gray-900/50"
            aria-live="polite"
            aria-busy="true"
        >
            <div className="flex items-center gap-2 rounded-full border border-gray-200/80 bg-white/90 px-3 py-1.5 text-xs font-medium text-gray-600 shadow-sm dark:border-gray-700 dark:bg-gray-900/90 dark:text-gray-300">
                <i className="fa-solid fa-spinner fa-spin text-indigo-500" aria-hidden />
                Carregando…
            </div>
        </div>
    );
}
