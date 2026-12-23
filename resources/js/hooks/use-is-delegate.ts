import { usePage } from '@inertiajs/react';

/** A signed-in delegate gets his own menu on the public pages too. */
export function useIsDelegate(): boolean {
    const user = usePage().props.auth.user as { role?: unknown } | null;

    return user?.role === 'delegate';
}
