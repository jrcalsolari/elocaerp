export default function CockpitSection({ children }) {
    return (
        <section className="rounded-2xl border border-gray-200/90 bg-white p-4 shadow-sm dark:border-gray-800 dark:bg-gray-900/95">
            {children}
        </section>
    );
}
