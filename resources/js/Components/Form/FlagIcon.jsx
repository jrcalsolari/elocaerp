import { useState } from 'react';

const sizeClasses = {
    sm: 'h-3 w-[1.125rem]',
    md: 'h-3.5 w-[1.35rem]',
};

export default function FlagIcon({
    src,
    code = '',
    title,
    size = 'md',
    className = '',
}) {
    const [failed, setFailed] = useState(false);
    const frame = sizeClasses[size] ?? sizeClasses.md;
    const label = String(code || '').trim().toUpperCase().slice(0, 2);

    if (!src || failed) {
        if (!label) {
            return null;
        }

        return (
            <span
                className={`inline-flex ${frame} shrink-0 items-center justify-center rounded-[2px] bg-gray-100 text-[8px] font-bold leading-none text-gray-600 ring-1 ring-black/10 dark:bg-gray-700 dark:text-gray-300 dark:ring-white/15 ${className}`}
                title={title}
                aria-hidden
            >
                {label}
            </span>
        );
    }

    return (
        <img
            src={src}
            alt=""
            title={title}
            draggable={false}
            loading="lazy"
            decoding="async"
            aria-hidden
            className={`inline-block ${frame} shrink-0 rounded-[2px] object-cover ring-1 ring-black/10 dark:ring-white/15 ${className}`}
            onError={() => setFailed(true)}
        />
    );
}
