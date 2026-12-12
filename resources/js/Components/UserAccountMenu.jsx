import ThemeToggle from '@/Components/ThemeToggle';
import { Link } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

function UserAvatar({ user, className = '' }) {
    const initial = (user?.name?.[0] ?? '?').toUpperCase();

    return (
        <div
            aria-hidden="true"
            className={`flex h-8 w-8 items-center justify-center rounded-full bg-indigo-100 text-sm font-semibold text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300 ${className}`}
        >
            {initial}
        </div>
    );
}

function DropdownMenu({ user, onClose, triggerRef }) {
    const ref = useRef(null);
    const [coords, setCoords] = useState({ top: 0, right: 8 });

    useLayoutEffect(() => {
        const update = () => {
            const trigger = triggerRef.current;

            if (!trigger) {
                return;
            }

            const rect = trigger.getBoundingClientRect();
            setCoords({
                top: rect.bottom + 4,
                right: Math.max(8, window.innerWidth - rect.right),
            });
        };

        update();
        window.addEventListener('resize', update);

        return () => window.removeEventListener('resize', update);
    }, [triggerRef]);

    useEffect(() => {
        const handleClick = (event) => {
            if (ref.current?.contains(event.target) || triggerRef.current?.contains(event.target)) {
                return;
            }

            onClose();
        };
        const handleEscape = (event) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        document.addEventListener('mousedown', handleClick);
        document.addEventListener('keydown', handleEscape);
        return () => {
            document.removeEventListener('mousedown', handleClick);
            document.removeEventListener('keydown', handleEscape);
        };
    }, [onClose, triggerRef]);

    return createPortal(
        <div
            ref={ref}
            role="menu"
            style={{ top: coords.top, right: coords.right }}
            className="fixed z-[100] w-64 rounded-lg border border-gray-200 bg-white py-1 shadow-lg dark:border-gray-700 dark:bg-gray-900"
        >
            <div className="border-b border-gray-100 px-3 py-2 dark:border-gray-800">
                <p className="truncate text-sm font-medium text-gray-800 dark:text-gray-100">{user?.name}</p>
                {user?.email && (
                    <p className="truncate text-xs text-gray-500 dark:text-gray-400">{user.email}</p>
                )}
            </div>
            <Link
                href={route('profile.edit')}
                className="flex w-full items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                role="menuitem"
                onClick={onClose}
            >
                <i className="fa-solid fa-user w-4 text-center" />
                Meu perfil
            </Link>
            <Link
                href={route('profile.api-tokens.index')}
                className="flex w-full items-center gap-2 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-800"
                role="menuitem"
                onClick={onClose}
            >
                <i className="fa-solid fa-key w-4 text-center" />
                Tokens da API
            </Link>
            <div className="px-3 py-2">
                <p className="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400">Tema</p>
                <ThemeToggle />
            </div>
            <div className="border-t border-gray-100 dark:border-gray-800">
                <Link
                    href={route('logout')}
                    method="post"
                    as="button"
                    className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800"
                    role="menuitem"
                    onClick={onClose}
                >
                    <i className="fa-solid fa-right-from-bracket w-4 text-center" />
                    Sair
                </Link>
            </div>
        </div>,
        document.body,
    );
}

export default function UserAccountMenu({ user, collapsed = false, variant = 'sidebar' }) {
    const [open, setOpen] = useState(false);
    const triggerRef = useRef(null);

    if (variant === 'dropdown') {
        return (
            <div className="relative">
                <button
                    ref={triggerRef}
                    type="button"
                    onClick={() => setOpen((value) => !value)}
                    className="flex items-center gap-1.5 rounded-md px-1.5 py-0.5 text-sm hover:bg-gray-100 dark:hover:bg-gray-800"
                    aria-label={user?.name ? `Conta de ${user.name}` : 'Menu da conta'}
                    aria-expanded={open}
                    aria-haspopup="menu"
                >
                    <UserAvatar user={user} className="h-7 w-7 text-xs" />
                    <span aria-hidden="true" className="hidden max-w-[8rem] truncate text-gray-700 lg:inline dark:text-gray-200">
                        {user?.name}
                    </span>
                    <i className={`fa-solid fa-chevron-down text-[10px] text-gray-400 ${open ? 'rotate-180' : ''}`} />
                </button>
                {open && <DropdownMenu user={user} onClose={() => setOpen(false)} triggerRef={triggerRef} />}
            </div>
        );
    }

    if (collapsed) {
        return (
            <div className="flex flex-col items-center gap-1">
                <UserAvatar user={user} className="h-9 w-9" title={user?.name} />
                <Link
                    href={route('profile.edit')}
                    title="Meu perfil"
                    className="flex h-9 w-9 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-user" />
                </Link>
                <ThemeToggle compact iconOnly />
                <Link
                    href={route('logout')}
                    method="post"
                    as="button"
                    title="Sair"
                    className="flex h-9 w-9 items-center justify-center rounded-md text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-right-from-bracket" />
                </Link>
            </div>
        );
    }

    return (
        <div className="space-y-2">
            <div className="px-2">
                <p className="truncate font-medium text-gray-800 dark:text-gray-100">{user?.name}</p>
                {user?.email && (
                    <p className="truncate text-xs text-gray-500 dark:text-gray-400">{user.email}</p>
                )}
            </div>

            <div className="space-y-0.5 border-t border-gray-200 pt-2 dark:border-gray-700">
                <Link
                    href={route('profile.edit')}
                    className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-user w-4 text-center" />
                    Meu perfil
                </Link>
                <Link
                    href={route('profile.api-tokens.index')}
                    className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-sm text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-key w-4 text-center" />
                    Tokens da API
                </Link>
                <ThemeToggle compact />
                <Link
                    href={route('logout')}
                    method="post"
                    as="button"
                    className="flex w-full items-center gap-2 rounded-md px-2 py-1.5 text-left text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800"
                >
                    <i className="fa-solid fa-right-from-bracket w-4 text-center" />
                    Sair
                </Link>
            </div>
        </div>
    );
}
