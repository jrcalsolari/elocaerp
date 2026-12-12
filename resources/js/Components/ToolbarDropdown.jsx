import { useEffect, useRef, useState } from 'react';

export default function ToolbarDropdown({ trigger, children, align = 'right', menuClassName = '' }) {
    const [open, setOpen] = useState(false);
    const rootRef = useRef(null);

    useEffect(() => {
        if (!open) {
            return undefined;
        }

        const onPointerDown = (event) => {
            if (!rootRef.current?.contains(event.target)) {
                setOpen(false);
            }
        };

        const onKeyDown = (event) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', onPointerDown);
        document.addEventListener('keydown', onKeyDown);

        return () => {
            document.removeEventListener('mousedown', onPointerDown);
            document.removeEventListener('keydown', onKeyDown);
        };
    }, [open]);

    const alignment = align === 'left' ? 'start-0' : 'end-0';

    return (
        <div ref={rootRef} className="relative inline-flex shrink-0">
            <div onClick={() => setOpen((value) => !value)}>{trigger}</div>
            {open && (
                <div
                    className={`absolute ${alignment} z-50 mt-1 min-w-[14rem] rounded-md border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900 ${menuClassName}`}
                >
                    {typeof children === 'function' ? children(() => setOpen(false)) : children}
                </div>
            )}
        </div>
    );
}
