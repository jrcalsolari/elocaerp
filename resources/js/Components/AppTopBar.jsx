import NotificationBell from '@/Components/NotificationBell';
import ThemeToggle from '@/Components/ThemeToggle';
import UserAccountMenu from '@/Components/UserAccountMenu';
import WorkspaceTabBar from '@/Components/WorkspaceTabBar';
import { usePage } from '@inertiajs/react';

export default function AppTopBar() {
    const user = usePage().props.auth?.user;

    return (
        <div className="flex h-10 shrink-0 items-stretch border-b border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900">
            <div className="min-w-0 flex-1 overflow-hidden pl-1">
                <WorkspaceTabBar embedded />
            </div>
            <div className="relative z-[60] flex shrink-0 items-center gap-1 border-l border-gray-200 px-1.5 dark:border-gray-700">
                <ThemeToggle compact iconOnly />
                <NotificationBell />
                <UserAccountMenu user={user} variant="dropdown" />
            </div>
        </div>
    );
}
