export default function ListRecordLink({ onClick, children }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400"
        >
            {children}
        </button>
    );
}
