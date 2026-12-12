import AppShell from '@/Layouts/AppShell';
import ConstrutorPageLoader from '@/Components/Construtor/ConstrutorPageLoader';
import { Head } from '@inertiajs/react';

export default function Show({ page }) {
    return (
        <AppShell
            fillMain
            header={
                <div>
                    <h1 className="text-xl font-semibold text-gray-900 dark:text-gray-100">{page.name}</h1>
                    {page.description && <p className="text-sm text-gray-500">{page.description}</p>}
                </div>
            }
        >
            <Head title={page.name} />
            <div className="flex h-full min-h-0 flex-col overflow-x-hidden overflow-y-auto" data-construtor-preview-scroll>
                <ConstrutorPageLoader page={page} />
            </div>
        </AppShell>
    );
}
