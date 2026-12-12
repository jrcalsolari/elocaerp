import Icon from '@/Components/Icon';
import { Link } from '@inertiajs/react';

export const stockOutlineLinkClass = 'inline-flex items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800';

export const stockProductButtonClass = 'text-left font-medium text-indigo-700 hover:underline dark:text-indigo-300';

export default function StockScreenLink({ href, icon, children }) {
    return (
        <Link href={href} className={stockOutlineLinkClass}>
            <Icon name={icon} className="mr-1.5" />
            {children}
        </Link>
    );
}
