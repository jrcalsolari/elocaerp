import { usePage } from '@inertiajs/react';
import { useCallback } from 'react';

export function usePermission() {
    const permissions = usePage().props.auth?.permissions ?? [];

    const can = useCallback(
        (permission) => {
            if (!permission) {
                return true;
            }

            if (Array.isArray(permission)) {
                return permission.some((item) => permissions.includes(item));
            }

            return permissions.includes(permission);
        },
        [permissions],
    );

    return { can, permissions };
}
