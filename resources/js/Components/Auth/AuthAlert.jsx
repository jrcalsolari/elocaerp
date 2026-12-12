export default function AuthAlert({ variant = 'success', children, className = '' }) {
    const styles =
        variant === 'success'
            ? 'border-emerald-300/30 bg-emerald-400/15 text-emerald-50 backdrop-blur-md'
            : 'border-indigo-300/30 bg-indigo-400/15 text-indigo-50 backdrop-blur-md';

    return (
        <div
            className={`mb-5 rounded-xl border px-4 py-3 text-sm leading-relaxed shadow-[inset_0_1px_0_rgba(255,255,255,0.1)] ${styles} ${className}`}
            role="status"
        >
            {children}
        </div>
    );
}
