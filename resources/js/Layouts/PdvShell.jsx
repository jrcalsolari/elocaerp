import { usePage } from '@inertiajs/react';
import Icon from '@/Components/Icon';

export default function PdvShell({
    title,
    subtitle,
    onExit,
    exitLabel = 'Sair do PDV',
    headerActions = null,
    footer = null,
    children,
}) {
    const { auth } = usePage().props;
    const user = auth?.user;

    return (
        <div className="flex h-screen flex-col overflow-hidden bg-[#dfe3e8] text-slate-900">
            <header className="flex shrink-0 items-center justify-between gap-3 bg-[#1e293b] px-4 py-2.5 text-white shadow-md">
                <div className="flex min-w-0 items-center gap-4">
                    {onExit && (
                        <button
                            type="button"
                            onClick={onExit}
                            className="inline-flex items-center gap-2 rounded border border-white/30 bg-white/10 px-4 py-2 text-sm font-bold uppercase tracking-wide hover:bg-white/20"
                        >
                            <Icon name="arrow-left" />
                            {exitLabel}
                        </button>
                    )}
                    <div className="min-w-0 border-l border-white/20 pl-4">
                        <h1 className="truncate text-lg font-bold uppercase tracking-wide">{title}</h1>
                        {subtitle && (
                            <p className="truncate text-xs text-slate-300">{subtitle}</p>
                        )}
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-2">
                    {headerActions}
                    {user && (
                        <span className="hidden items-center gap-2 rounded bg-white/10 px-3 py-1.5 text-xs font-semibold uppercase tracking-wide text-slate-200 sm:inline-flex">
                            <Icon name="id-badge" />
                            {user.name}
                        </span>
                    )}
                </div>
            </header>

            <main className="min-h-0 flex-1 overflow-hidden">{children}</main>

            {footer && (
                <footer className="shrink-0 border-t-2 border-slate-400 bg-[#1e293b] px-4 py-2 text-slate-200">
                    {footer}
                </footer>
            )}
        </div>
    );
}
